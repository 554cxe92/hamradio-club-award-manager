<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AiChatService;
use App\Services\PropagationMatrixService;
use App\Services\SolarDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PropagationController extends Controller
{
    public function __construct(
        private SolarDataService $solar,
        private PropagationMatrixService $matrix,
        private AiChatService $ai,
    ) {}

    public function show(): View
    {
        $solar  = $this->solar->getData();
        $matrix = $this->matrix->build($solar);
        $isDay  = $this->matrix->isDay();

        return view('dashboard.propagation', compact('solar', 'matrix', 'isDay'));
    }

    /** Longest chat message an operator can send (also the input's maxlength). */
    public const MAX_MESSAGE_LENGTH = 2000;

    /** Longest history entry passed on; AI replies are capped at 600 tokens, so this is generous. */
    private const MAX_HISTORY_CONTENT = 8000;

    /** C0 control characters except tab, LF and CR, plus DEL. */
    private const CONTROL_CHARS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    public function chat(Request $request): JsonResponse
    {
        $raw = $request->input('message');
        if (!is_string($raw)) {
            return response()->json(['error' => 'Empty message'], 422);
        }
        $message = trim($raw);

        if ($message === '') {
            return response()->json(['error' => 'Empty message'], 422);
        }
        if (preg_match(self::CONTROL_CHARS, $message)) {
            return response()->json(['error' => 'The message contains invalid characters.'], 422);
        }
        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            return response()->json(['error' => 'The message is too long (max ' . self::MAX_MESSAGE_LENGTH . ' characters).'], 422);
        }

        $solar   = $this->solar->getData();
        $matrix  = $this->matrix->build($solar);
        $context = $this->buildSystemPrompt($solar, $matrix);

        // History comes back from the browser (sessionStorage), so treat it as untrusted:
        // drop malformed entries, strip control characters and cap the length.
        $history = $request->input('history', []);
        $history = collect(is_array($history) ? $history : [])
            ->filter(fn ($m) => is_array($m)
                && in_array($m['role'] ?? null, ['user', 'assistant'], true)
                && is_string($m['content'] ?? null))
            ->map(fn ($m) => [
                'role'    => $m['role'],
                'content' => mb_substr((string) preg_replace(self::CONTROL_CHARS, '', $m['content']), 0, self::MAX_HISTORY_CONTENT),
            ])
            ->filter(fn ($m) => trim($m['content']) !== '')
            ->take(-10)
            ->values()
            ->toArray();

        $history[] = ['role' => 'user', 'content' => $message];

        try {
            $reply = $this->ai->chat($context, $history);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'AI service unavailable. Please try again later.'], 503);
        }

        return response()->json(['reply' => $reply]);
    }

    private function buildSystemPrompt(array $solar, array $matrix): string
    {
        $gridsquare = config('club.gridsquare', 'JJ00aa');
        $callsign   = config('club.callsign', 'XX0XXX');

        $kStatus = match (true) {
            $solar['kindex'] >= 5 => 'STORM — severe disruption expected',
            $solar['kindex'] >= 4 => 'ACTIVE — notable disruption',
            $solar['kindex'] >= 3 => 'UNSETTLED',
            $solar['kindex'] >= 2 => 'QUIET',
            default               => 'VERY QUIET — excellent conditions',
        };

        $rows = '';
        foreach ($matrix as $band => $continents) {
            $cells = implode(', ', array_map(
                fn ($c, $d) => "$c:{$d['label']}",
                array_keys($continents),
                array_values($continents)
            ));
            $rows .= "  $band → $cells\n";
        }

        return <<<EOT
You are an expert amateur radio propagation analyst and experienced DX operator (callsign elmer).
The station is {$callsign} located at gridsquare {$gridsquare}.
Answer concisely and practically in plain text. No markdown. Focus on actionable operating advice.
Keep replies under 120 words unless a detailed question is asked.

Current solar conditions ({$solar['updated']}):
  SFI: {$solar['sfi']} · K-Index: {$solar['kindex']} ({$kStatus}) · A-Index: {$solar['aindex']}
  Sunspots: {$solar['sunspots']} · X-Ray: {$solar['xray']} · Solar Wind: {$solar['solar_wind']} km/s

Propagation matrix from {$gridsquare} (scores: Excellent/Good/Fair/Poor/Closed):
{$rows}
EOT;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Qso;
use App\Models\ScheduledTaskLog;
use App\Models\SwlEntry;
use App\Services\DxccLookupService;
use Illuminate\Console\Command;

class EnrichDxcc extends Command
{
    protected $signature   = 'dxcc:enrich
                                {--limit=200 : Max QSOs to process per run}
                                {--profile=  : Restrict to a single profile ID}';

    protected $description = 'Enrich QSOs with missing DXCC data from Club Log API / static table';

    public function handle(DxccLookupService $dxcc): int
    {
        $limit     = (int) $this->option('limit');
        $profileId = $this->option('profile') ? (int) $this->option('profile') : null;

        $cmdLabel = 'dxcc:enrich --limit=' . $limit;
        $taskLog  = ScheduledTaskLog::start($cmdLabel);

        // ── QSOs ─────────────────────────────────────────────────────────────
        $qsoQuery = Qso::whereNull('dxcc')->select(['id', 'call']);
        if ($profileId !== null) {
            $qsoQuery->whereHas('log', fn($q) => $q->where('profile_id', $profileId));
        }

        // ── SWL entries ───────────────────────────────────────────────────────
        $swlQuery = SwlEntry::whereNull('swl_dxcc')->select(['id', 'swl_call']);
        if ($profileId !== null) {
            $swlQuery->whereHas('qso.log', fn($q) => $q->where('profile_id', $profileId));
        }

        $totalQso = $qsoQuery->count();
        $totalSwl = $swlQuery->count();

        if ($totalQso === 0 && $totalSwl === 0) {
            $this->info('No QSOs or SWL entries with missing DXCC — nothing to do.');
            $taskLog->finish(self::SUCCESS, 'Nothing to do.');
            return self::SUCCESS;
        }

        $this->info("Found {$totalQso} QSO(s) and {$totalSwl} SWL entry/entries with missing DXCC. Processing up to {$limit} each…");

        // Enrich QSOs
        $qsoUpdates = [];
        foreach ($qsoQuery->limit($limit)->get()->groupBy('call') as $call => $group) {
            $data = $dxcc->lookup($call);
            if ($data) {
                foreach ($group as $qso) { $qsoUpdates[$qso->id] = $data; }
            }
        }
        foreach ($qsoUpdates as $id => $data) {
            Qso::where('id', $id)->update(array_filter([
                'dxcc'    => $data['dxcc']    ?? null,
                'country' => $data['country'] ?? null,
                'cont'    => $data['cont']    ?? null,
                'cqz'     => $data['cqz']     ?? null,
                'ituz'    => $data['ituz']    ?? null,
            ], fn($v) => $v !== null));
        }

        // Enrich SWL entries
        $swlUpdates = [];
        foreach ($swlQuery->limit($limit)->get()->groupBy('swl_call') as $call => $group) {
            $data = $dxcc->lookup($call);
            if ($data) {
                foreach ($group as $entry) { $swlUpdates[$entry->id] = $data; }
            }
        }
        foreach ($swlUpdates as $id => $data) {
            SwlEntry::where('id', $id)->update(array_filter([
                'swl_dxcc'    => $data['dxcc']    ?? null,
                'swl_country' => $data['country'] ?? null,
            ], fn($v) => $v !== null));
        }

        $remainingQso = Qso::whereNull('dxcc')->when(
            $profileId, fn($q) => $q->whereHas('log', fn($q2) => $q2->where('profile_id', $profileId))
        )->count();
        $remainingSwl = SwlEntry::whereNull('swl_dxcc')->when(
            $profileId, fn($q) => $q->whereHas('qso.log', fn($q2) => $q2->where('profile_id', $profileId))
        )->count();

        $summary = sprintf(
            'Enriched %d QSO(s) and %d SWL entry/entries. Remaining: %d QSO(s), %d SWL.',
            count($qsoUpdates), count($swlUpdates), $remainingQso, $remainingSwl
        );
        $this->info($summary);
        $taskLog->finish(self::SUCCESS, $summary);

        return self::SUCCESS;
    }
}

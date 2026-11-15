<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Chat backend for the propagation advisor ("elmer").
 *
 * Provider is selected via AI_PROVIDER (config('services.ai.provider')):
 *   - venice : Venice.ai, OpenAI-compatible /chat/completions
 *   - ollama : Ollama Cloud or a self-hosted Ollama, native /api/chat
 */
class AiChatService
{
    public function chat(string $systemPrompt, array $messages, int $maxTokens = 600): string
    {
        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $messages
        );

        return match ($this->provider()) {
            'venice' => $this->venice($messages, $maxTokens),
            'ollama' => $this->ollama($messages, $maxTokens),
            default  => throw new \RuntimeException('Unknown AI_PROVIDER: ' . $this->provider()),
        };
    }

    public function provider(): string
    {
        return strtolower((string) config('services.ai.provider', 'venice'));
    }

    public function model(): ?string
    {
        return config('services.' . $this->provider() . '.model');
    }

    private function venice(array $messages, int $maxTokens): string
    {
        $response = Http::withToken(config('services.venice.api_key'))
            ->acceptJson()
            ->timeout(120)
            ->post(rtrim(config('services.venice.base_url'), '/') . '/chat/completions', [
                'model'                 => config('services.venice.model'),
                'messages'              => $messages,
                'stream'                => false,
                'max_completion_tokens' => $maxTokens,
                'temperature'           => 0.7,
                'venice_parameters'     => [
                    // Use only our own system prompt, not Venice's default one.
                    'include_venice_system_prompt' => false,
                    // Reasoning tokens would eat into the small completion budget.
                    'disable_thinking'             => true,
                    'strip_thinking_response'      => true,
                ],
            ]);

        if (! $response->ok()) {
            throw new \RuntimeException(
                'Venice API error ' . $response->status() . ': ' . $response->body()
            );
        }

        return (string) $response->json('choices.0.message.content', '');
    }

    private function ollama(array $messages, int $maxTokens): string
    {
        $response = Http::withToken(config('services.ollama.api_key'))
            ->timeout(120)
            ->post(rtrim(config('services.ollama.base_url'), '/') . '/api/chat', [
                'model'    => config('services.ollama.model'),
                'messages' => $messages,
                'stream'   => false,
                'options'  => ['num_predict' => $maxTokens, 'temperature' => 0.7],
            ]);

        if (! $response->ok()) {
            throw new \RuntimeException(
                'Ollama API error ' . $response->status() . ': ' . $response->body()
            );
        }

        return (string) $response->json('message.content', '');
    }
}

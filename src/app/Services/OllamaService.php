<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class OllamaService
{
    public function chat(string $systemPrompt, array $messages, int $maxTokens = 600): string
    {
        $response = Http::withToken(config('services.ollama.api_key'))
            ->timeout(120)
            ->post(config('services.ollama.base_url') . '/api/chat', [
                'model'    => config('services.ollama.model'),
                'messages' => array_merge(
                    [['role' => 'system', 'content' => $systemPrompt]],
                    $messages
                ),
                'stream'  => false,
                'options' => ['num_predict' => $maxTokens, 'temperature' => 0.7],
            ]);

        if (! $response->ok()) {
            throw new \RuntimeException(
                'Ollama API error ' . $response->status() . ': ' . $response->body()
            );
        }

        return $response->json('message.content', '');
    }
}

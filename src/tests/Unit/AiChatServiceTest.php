<?php

namespace Tests\Unit;

use App\Services\AiChatService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatServiceTest extends TestCase
{
    public function test_venice_provider_calls_openai_compatible_endpoint(): void
    {
        config([
            'services.ai.provider'   => 'venice',
            'services.venice.base_url' => 'https://api.venice.ai/api/v1',
            'services.venice.api_key'  => 'test-key',
            'services.venice.model'    => 'google-gemma-4-31b-it',
        ]);

        Http::fake([
            'api.venice.ai/*' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => '20m is open to NA.']]],
            ]),
        ]);

        $reply = (new AiChatService())->chat('You are elmer.', [['role' => 'user', 'content' => 'Which band?']]);

        $this->assertSame('20m is open to NA.', $reply);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.venice.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'google-gemma-4-31b-it'
                && $request['messages'][0] === ['role' => 'system', 'content' => 'You are elmer.']
                && $request['venice_parameters']['include_venice_system_prompt'] === false;
        });
    }

    public function test_venice_error_is_raised_with_status(): void
    {
        config(['services.ai.provider' => 'venice', 'services.venice.api_key' => 'x']);

        Http::fake(['api.venice.ai/*' => Http::response(['error' => 'INSUFFICIENT_BALANCE'], 402)]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Venice API error 402');

        (new AiChatService())->chat('sys', [['role' => 'user', 'content' => 'hi']]);
    }

    public function test_ollama_provider_still_supported(): void
    {
        config([
            'services.ai.provider'     => 'ollama',
            'services.ollama.base_url' => 'https://ollama.com',
            'services.ollama.model'    => 'gemma4:31b-cloud',
        ]);

        Http::fake(['ollama.com/*' => Http::response(['message' => ['content' => 'ok']])]);

        $this->assertSame('ok', (new AiChatService())->chat('sys', [['role' => 'user', 'content' => 'hi']]));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://ollama.com/api/chat');
    }
}

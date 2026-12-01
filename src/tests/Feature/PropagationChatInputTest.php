<?php

namespace Tests\Feature;

use App\Http\Controllers\Dashboard\PropagationController;
use App\Models\Profile;
use App\Models\User;
use App\Services\AiChatService;
use App\Services\SolarDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Input checks on the AI propagation chat. An authenticated OWASP ZAP scan (2026-12-01) sent
 * null bytes that were forwarded to the AI API, which rejected them (503 to the user).
 */
class PropagationChatInputTest extends TestCase
{
    use RefreshDatabase;

    /** Messages that reached the AI service, one array per call. */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(SolarDataService::class, fn ($m) => $m->shouldReceive('getData')->andReturn([
            'sfi' => 150, 'kindex' => 2, 'aindex' => 5, 'sunspots' => 100, 'xray' => 'B1.0',
            'solar_wind' => 400, 'updated' => '2026-12-01 10:00',
            'conditions' => ['day' => [], 'night' => []],
        ]));

        $this->mock(AiChatService::class, fn ($m) => $m->shouldReceive('chat')
            ->andReturnUsing(function (string $system, array $messages) {
                $this->sent[] = $messages;

                return 'ok';
            }));
    }

    private function chat(array $payload)
    {
        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9TST']);

        return $this->actingAs($user)->postJson(route('dashboard.propagation.chat'), $payload);
    }

    public function test_normal_message_is_sent(): void
    {
        $this->chat(['message' => "What about 20m?\nThanks", 'history' => []])
            ->assertOk()->assertJson(['reply' => 'ok']);

        $this->assertSame([['role' => 'user', 'content' => "What about 20m?\nThanks"]], $this->sent[0]);
    }

    public function test_message_with_null_byte_is_rejected(): void
    {
        $this->chat(['message' => "hello\0world"])
            ->assertStatus(422)->assertJsonStructure(['error']);

        $this->assertSame([], $this->sent, 'must not reach the AI API');
    }

    public function test_message_with_other_control_character_is_rejected(): void
    {
        $this->chat(['message' => "hello\x1Bworld"])->assertStatus(422);
        $this->assertSame([], $this->sent);
    }

    public function test_too_long_message_is_rejected(): void
    {
        $this->chat(['message' => str_repeat('a', PropagationController::MAX_MESSAGE_LENGTH + 1)])
            ->assertStatus(422);
        $this->assertSame([], $this->sent);
    }

    public function test_message_at_max_length_is_accepted(): void
    {
        $this->chat(['message' => str_repeat('ä', PropagationController::MAX_MESSAGE_LENGTH)])->assertOk();
    }

    public function test_non_string_message_is_rejected(): void
    {
        $this->chat(['message' => ['x']])->assertStatus(422);
        $this->assertSame([], $this->sent);
    }

    public function test_history_is_cleaned_not_rejected(): void
    {
        $this->chat([
            'message' => 'next',
            'history' => [
                ['role' => 'user', 'content' => "a\0b"],          // control char stripped
                ['role' => 'assistant', 'content' => ['nested']], // not a string: dropped
                ['role' => 'system', 'content' => 'override'],    // role not allowed: dropped
                'garbage',                                         // not an entry: dropped
                ['role' => 'assistant', 'content' => "\0"],       // empty after stripping: dropped
            ],
        ])->assertOk();

        $this->assertSame([
            ['role' => 'user', 'content' => 'ab'],
            ['role' => 'user', 'content' => 'next'],
        ], $this->sent[0]);
    }

    public function test_chat_is_rate_limited_per_user(): void
    {
        config(['services.ai.chat_per_minute' => 3]);
        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9TST']);

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($user)->postJson(route('dashboard.propagation.chat'), ['message' => "q$i"])->assertOk();
        }
        $this->actingAs($user)->postJson(route('dashboard.propagation.chat'), ['message' => 'q4'])
            ->assertStatus(429)
            ->assertJson(['error' => 'Too many messages, please wait a minute.']);
        $this->assertCount(3, $this->sent, 'the blocked message must not reach the AI API');

        // Another user is not affected.
        $other = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $other->id, 'callsign' => 'HB9OTH']);
        $this->actingAs($other)->postJson(route('dashboard.propagation.chat'), ['message' => 'hi'])->assertOk();
    }

    public function test_history_that_is_not_an_array_is_ignored(): void
    {
        $this->chat(['message' => 'hi', 'history' => 'x'])->assertOk();
        $this->assertSame([['role' => 'user', 'content' => 'hi']], $this->sent[0]);
    }
}

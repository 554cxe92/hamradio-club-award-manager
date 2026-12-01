<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Mail\PasswordResetMail;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Brute-force and abuse limits on the guest auth forms (login, register, password reset).
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-9!';

    private function member(string $callsign = 'HB9TST', ?string $email = null): User
    {
        $user = User::factory()->create([
            'password' => self::PASSWORD, 'role' => 'operator',
            'must_change_password' => false, 'email' => $email,
        ]);
        Profile::create(['user_id' => $user->id, 'callsign' => $callsign]);

        return $user;
    }

    private function login(string $callsign, string $password, string $ip = '203.0.113.10')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from(route('auth.login'))
            ->post(route('auth.login.store'), ['callsign' => $callsign, 'password' => $password]);
    }

    private function failLogins(int $n, string $callsign = 'HB9TST', string $ip = '203.0.113.10'): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->login($callsign, 'wrong-password', $ip)
                ->assertSessionHasErrors(['callsign' => 'Invalid callsign or password.']);
        }
    }

    public function test_login_locks_after_too_many_failures_even_with_correct_password(): void
    {
        $this->member();
        $this->failLogins(LoginController::MAX_FAILED_ATTEMPTS);

        $this->login('HB9TST', self::PASSWORD)
            ->assertRedirect(route('auth.login'))
            ->assertSessionHasErrors('callsign');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('callsign'));
        $this->assertGuest();
    }

    public function test_login_works_again_after_the_lockout(): void
    {
        $this->member();
        $this->failLogins(LoginController::MAX_FAILED_ATTEMPTS);

        $this->travel(LoginController::LOCKOUT_SECONDS + 1)->seconds();

        $this->login('hb9tst', self::PASSWORD)->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_successful_login_resets_the_failure_count(): void
    {
        $this->member();
        $this->failLogins(LoginController::MAX_FAILED_ATTEMPTS - 1);
        $this->login('HB9TST', self::PASSWORD)->assertSessionHasNoErrors();
        $this->post(route('auth.logout'));

        // A fresh set of attempts is allowed.
        $this->failLogins(LoginController::MAX_FAILED_ATTEMPTS - 1);
        $this->login('HB9TST', self::PASSWORD)->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_lockout_is_per_ip(): void
    {
        $this->member();
        $this->failLogins(LoginController::MAX_FAILED_ATTEMPTS, ip: '203.0.113.10');

        // The member logging in from elsewhere is not locked out by an attacker.
        $this->login('HB9TST', self::PASSWORD, '198.51.100.20')->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_login_is_limited_per_ip_across_callsigns(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->login("HB9X$i", 'wrong-password')
                ->assertSessionHasErrors(['callsign' => 'Invalid callsign or password.']);
        }

        $this->login('HB9XZZ', 'wrong-password')->assertSessionHasErrors('callsign');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('callsign'));
    }

    public function test_forgot_password_mails_at_most_three_per_callsign_per_hour(): void
    {
        Mail::fake();
        $this->member('HB9TST', 'member@example.org');

        for ($i = 0; $i < 4; $i++) {
            // Different IPs, so only the per-callsign limit applies.
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.$i"])
                ->from(route('auth.forgot-password'))
                ->post(route('auth.forgot-password.store'), ['callsign' => 'hb9tst']);
        }

        Mail::assertSent(PasswordResetMail::class, 3);
        $this->assertStringContainsString('Too many attempts', session('errors')->first('callsign'));

        // The error is shown on the form.
        $this->get(route('auth.forgot-password'))->assertSee('Too many attempts');
    }

    public function test_register_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('auth.register.store'), [
                'callsign' => "HB9R$i", 'password' => 'Str0ng-Pass!x', 'password_confirmation' => 'Str0ng-Pass!x',
            ]);
            $this->post(route('auth.logout'));
        }

        $this->post(route('auth.register.store'), [
            'callsign' => 'HB9RZZ', 'password' => 'Str0ng-Pass!x', 'password_confirmation' => 'Str0ng-Pass!x',
        ])->assertSessionHasErrors('callsign');

        $this->assertDatabaseMissing('profiles', ['callsign' => 'HB9RZZ']);
        $this->assertDatabaseCount('profiles', 10);
    }

    public function test_reset_password_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('auth.reset-password.store'), [
                'token' => "guess$i", 'password' => 'Str0ng-Pass!x', 'password_confirmation' => 'Str0ng-Pass!x',
            ])->assertSessionHasErrors(['token' => 'This reset link is invalid or has expired.']);
        }

        $this->post(route('auth.reset-password.store'), [
            'token' => 'guess-more', 'password' => 'Str0ng-Pass!x', 'password_confirmation' => 'Str0ng-Pass!x',
        ])->assertSessionHasErrors('token');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('token'));
    }
}

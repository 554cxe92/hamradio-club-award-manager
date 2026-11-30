<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Regressions for the 500 errors found by the authenticated ZAP scan (2026-11-30):
 * manipulated input must give a validation error, never a server error.
 */
class MalformedInputTest extends TestCase
{
    use RefreshDatabase;

    private function operator(): User
    {
        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9TST']);

        return $user;
    }

    public function test_profile_name_longer_than_128_chars_is_rejected(): void
    {
        $user = $this->operator();

        $this->withoutMiddleware()->actingAs($user)
            ->patch(route('dashboard.profile.update'), [
                'callsign' => 'HB9TST',
                'name'     => str_repeat('A', 129),
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_profile_name_of_128_chars_is_saved(): void
    {
        $user = $this->operator();
        $name = str_repeat('A', 128);

        $this->withoutMiddleware()->actingAs($user)
            ->patch(route('dashboard.profile.update'), ['callsign' => 'HB9TST', 'name' => $name])   // no email field
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $name]);
    }

    public function test_profile_email_longer_than_column_is_rejected(): void
    {
        $user = $this->operator();

        $this->withoutMiddleware()->actingAs($user)
            ->patch(route('dashboard.profile.update'), [
                'callsign' => 'HB9TST',
                'email'    => str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.ch',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_strong_password_rule_rejects_array(): void
    {
        $v = Validator::make(['password' => ['Ab1!xxxxYY']], ['password' => [new StrongPassword]]);

        $this->assertTrue($v->fails());
    }

    public function test_register_with_array_password_is_a_validation_error(): void
    {
        $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9ARR',
            'password'              => ['x'],
            'password_confirmation' => ['x'],
        ])->assertSessionHasErrors('password');
    }

    public function test_auth_pages_survive_array_old_input(): void
    {
        foreach (['auth.login', 'auth.register', 'auth.forgot-password'] as $route) {
            $this->withSession(['_old_input' => ['callsign' => ['x']]])
                ->get(route($route))
                ->assertOk();
        }
    }

    public function test_forgot_password_with_array_callsign_redirects_back(): void
    {
        $this->from(route('auth.forgot-password'))
            ->post(route('auth.forgot-password.store'), ['callsign' => ['x']])
            ->assertRedirect(route('auth.forgot-password'))
            ->assertSessionHasErrors('callsign');

        $this->get(route('auth.forgot-password'))->assertOk();
    }

    public function test_profile_page_survives_array_old_input(): void
    {
        $this->actingAs($this->operator())
            ->withSession(['_old_input' => ['callsign' => ['x'], 'name' => ['x'], 'email' => ['x']]])
            ->get(route('dashboard.profile'))
            ->assertOk();
    }
}

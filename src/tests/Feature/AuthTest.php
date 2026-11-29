<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    // ── Registration ──────────────────────────────────────────────────────────

    public function test_first_registered_user_becomes_admin(): void
    {
        $response = $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9VC',
            'password'              => 'SeCret1234!',
            'password_confirmation' => 'SeCret1234!',
        ]);

        $response->assertRedirect(route('admin.index'));
        $this->assertDatabaseHas('profiles', ['callsign' => 'HB9VC']);
        $this->assertEquals('admin', User::first()->role);
    }

    public function test_subsequent_user_becomes_operator(): void
    {
        $existing = User::factory()->create();
        Profile::create(['user_id' => $existing->id, 'callsign' => 'HB9ADM']);

        $response = $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9NEW',
            'password'              => 'SeCret1234!',
            'password_confirmation' => 'SeCret1234!',
        ]);

        $response->assertRedirect(route('dashboard.index'));
        $newProfile = Profile::where('callsign', 'HB9NEW')->first();
        $this->assertEquals('operator', $newProfile->user->role);
    }

    public function test_callsign_is_uppercased_on_registration(): void
    {
        $this->post(route('auth.register.store'), [
            'callsign'              => 'hb9vc',
            'password'              => 'SeCret1234!',
            'password_confirmation' => 'SeCret1234!',
        ]);

        $this->assertDatabaseHas('profiles', ['callsign' => 'HB9VC']);
    }

    public function test_duplicate_callsign_fails_registration(): void
    {
        $user = User::factory()->create();
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9VC']);

        $response = $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9VC',
            'password'              => 'SeCret1234!',
            'password_confirmation' => 'SeCret1234!',
        ]);

        $response->assertSessionHasErrors('callsign');
    }

    public function test_weak_password_fails_registration(): void
    {
        $response = $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9VC',
            'password'              => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_callsign_with_invalid_characters_fails_registration(): void
    {
        $response = $this->post(route('auth.register.store'), [
            'callsign'              => 'HB9 VC',
            'password'              => 'SeCret1234!',
            'password_confirmation' => 'SeCret1234!',
        ]);

        $response->assertSessionHasErrors('callsign');
    }

    // ── Login ─────────────────────────────────────────────────────────────────

    public function test_operator_can_login_with_correct_callsign_and_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('SeCret1234!'),
            'role'     => 'operator',
        ]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9VC']);

        $response = $this->post(route('auth.login.store'), [
            'callsign' => 'HB9VC',
            'password' => 'SeCret1234!',
        ]);

        $response->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_login_redirects_to_admin(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('SeCret1234!'),
            'role'     => 'admin',
        ]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9ADM']);

        $response = $this->post(route('auth.login.store'), [
            'callsign' => 'HB9ADM',
            'password' => 'SeCret1234!',
        ]);

        $response->assertRedirect(route('admin.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_callsign_is_case_insensitive(): void
    {
        $user = User::factory()->create(['password' => Hash::make('SeCret1234!')]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9VC']);

        $response = $this->post(route('auth.login.store'), [
            'callsign' => 'hb9vc',
            'password' => 'SeCret1234!',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_rejects_login(): void
    {
        $user = User::factory()->create(['password' => Hash::make('SeCret1234!')]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9VC']);

        $response = $this->post(route('auth.login.store'), [
            'callsign' => 'HB9VC',
            'password' => 'WrongPass!',
        ]);

        $response->assertSessionHasErrors('callsign');
        $this->assertGuest();
    }

    public function test_unknown_callsign_rejects_login(): void
    {
        $response = $this->post(route('auth.login.store'), [
            'callsign' => 'XX9UNKNOWN',
            'password' => 'SeCret1234!',
        ]);

        $response->assertSessionHasErrors('callsign');
        $this->assertGuest();
    }

    // ── Logout ────────────────────────────────────────────────────────────────

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9VC']);

        $response = $this->actingAs($user)->post(route('auth.logout'));

        $response->assertRedirect(route('home'));
        $this->assertGuest();
    }

    // ── Middleware guards ─────────────────────────────────────────────────────

    public function test_guest_is_redirected_from_dashboard(): void
    {
        $response = $this->get(route('dashboard.index'));

        $response->assertRedirect(route('auth.login'));
    }

    public function test_operator_is_forbidden_from_admin(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9OP']);

        $response = $this->actingAs($user)->get(route('admin.index'));

        $response->assertForbidden();
    }
}

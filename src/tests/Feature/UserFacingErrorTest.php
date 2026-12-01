<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Support\UserFacingError;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

/**
 * Error responses must not pass internal exception messages (SQL, URLs,
 * paths) to the client; found by the authenticated OWASP ZAP scan (2026-12-01).
 */
class UserFacingErrorTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_runtime_exception_message_is_shown(): void
    {
        Exceptions::fake();

        $msg = UserFacingError::message(new \RuntimeException('LoTW configuration incomplete.'), 'fallback');

        $this->assertSame('LoTW configuration incomplete.', $msg);
        Exceptions::assertNothingReported();
    }

    public function test_database_error_is_hidden_and_reported(): void
    {
        Exceptions::fake();
        $e = new QueryException('mysql', 'select * from users where password = ?', ['secret'], new \PDOException('SQLSTATE[42S22]'));

        $msg = UserFacingError::message($e, 'Something went wrong.');

        $this->assertSame('Something went wrong.', $msg);
        Exceptions::assertReported(QueryException::class);
    }

    public function test_http_client_error_is_hidden(): void
    {
        Exceptions::fake();

        $msg = UserFacingError::message(new ConnectionException('cURL error 7: https://api.example.org/?key=SECRET'), 'Service unavailable.');

        $this->assertSame('Service unavailable.', $msg);
        Exceptions::assertReported(ConnectionException::class);
    }

    public function test_report_can_be_skipped_when_caller_logs(): void
    {
        Exceptions::fake();

        UserFacingError::message(new \LogicException('internal'), 'fallback', report: false);

        Exceptions::assertNothingReported();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9FNT']);

        return $admin;
    }

    public function test_font_upload_without_file_is_422(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.fonts.upload'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('font');
    }

    // An invalid .ttf (parse error → 422, file removed) can't be tested here: FPDF's
    // makefont.php runs its own CLI block when loaded under PHP_SAPI=cli. Checked
    // against the running app (PHP-FPM) with curl instead.

    public function test_font_upload_with_wrong_extension_is_422(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.fonts.upload'), [
                'font' => UploadedFile::fake()->createWithContent('font.woff', 'x'),
            ])
            ->assertStatus(422)
            ->assertJson(['error' => 'Only TTF/OTF files are accepted.']);
    }
}

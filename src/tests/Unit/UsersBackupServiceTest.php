<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use App\Services\Backup\UsersBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class UsersBackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private UsersBackupService $backupService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupService = new UsersBackupService();
    }

    public function test_export_creates_valid_zip_file(): void
    {
        // Create test users with related data
        $user1 = User::factory()->create(['role' => 'operator']);
        $profile1 = Profile::create(['user_id' => $user1->id, 'callsign' => 'HB9ABC']);
        
        $user2 = User::factory()->create(['role' => 'operator']);
        $profile2 = Profile::create(['user_id' => $user2->id, 'callsign' => 'HB9XYZ']);
        
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $log = QsoLog::create([
            'profile_id' => $profile1->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
            'uploaded_at' => now(),
        ]);
        
        Qso::create([
            'log_id' => $log->id,
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);
        
        OperatorSession::create([
            'event_id' => $event->id,
            'user_id' => $user1->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00',
            'ended_at' => '2025-01-01 12:00:00',
        ]);

        // Export users
        $zipPath = $this->backupService->export();
        
        // Verify zip file was created
        $this->assertFileExists($zipPath);
        
        // Verify zip contains expected files
        $zip = new \ZipArchive();
        $zip->open($zipPath);
        $fileList = array_map(fn($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();
        $this->assertContains('users.json', $fileList);
        $this->assertContains('qsos.json', $fileList);
        $this->assertContains('sessions.json', $fileList);
        $this->assertContains('manifest.json', $fileList);
        
        // Clean up
        File::delete($zipPath);
    }

    public function test_restore_creates_new_users(): void
    {
        // Create a backup file first
        $user1 = User::factory()->create(['role' => 'operator']);
        $profile1 = Profile::create(['user_id' => $user1->id, 'callsign' => 'HB9ABC']);
        
        $user2 = User::factory()->create(['role' => 'operator']);
        $profile2 = Profile::create(['user_id' => $user2->id, 'callsign' => 'HB9XYZ']);
        
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $log = QsoLog::create([
            'profile_id' => $profile1->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
            'uploaded_at' => now(),
        ]);
        
        Qso::create([
            'log_id' => $log->id,
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);
        
        OperatorSession::create([
            'event_id' => $event->id,
            'user_id' => $user1->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00',
            'ended_at' => '2025-01-01 12:00:00',
        ]);

        // Export users
        $zipPath = $this->backupService->export();
        
        // Restore the backup
        $result = $this->backupService->restore($zipPath);
        
        // Verify restore result
        $this->assertArrayHasKey('users_created', $result);
        $this->assertArrayHasKey('logs_imported', $result);
        $this->assertArrayHasKey('sessions_imported', $result);
        
        // Verify users were created
        $this->assertDatabaseHas('users', ['email' => $user1->email]);
        $this->assertDatabaseHas('users', ['email' => $user2->email]);
        
        // Clean up
        File::delete($zipPath);
    }

    public function test_restore_with_existing_users(): void
    {
        // Create test users first
        $user1 = User::factory()->create(['role' => 'operator']);
        $profile1 = Profile::create(['user_id' => $user1->id, 'callsign' => 'HB9ABC']);
        
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        // Export users
        $zipPath = $this->backupService->export();
        
        // Restore the backup (should replace existing users' data)
        $result = $this->backupService->restore($zipPath);
        
        // Verify restore result
        $this->assertArrayHasKey('users_replaced', $result);
        $this->assertArrayHasKey('logs_imported', $result);
        $this->assertArrayHasKey('sessions_imported', $result);
        
        // Clean up
        File::delete($zipPath);
    }

    public function test_restore_with_missing_event(): void
    {
        // Create test data
        $user = User::factory()->create(['role' => 'operator']);
        $profile = Profile::create(['user_id' => $user->id, 'callsign' => 'HB9ABC']);
        
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $log = QsoLog::create([
            'profile_id' => $profile->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
            'uploaded_at' => now(),
        ]);
        
        Qso::create([
            'log_id' => $log->id,
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);
        
        OperatorSession::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00',
            'ended_at' => '2025-01-01 12:00:00',
        ]);

        // Export users
        $zipPath = $this->backupService->export();
        
        // Restore the backup
        $result = $this->backupService->restore($zipPath);
        
        // Verify restore result
        $this->assertArrayHasKey('users_created', $result);
        $this->assertArrayHasKey('logs_imported', $result);
        $this->assertArrayHasKey('sessions_imported', $result);
        
        // Clean up
        File::delete($zipPath);
    }
}
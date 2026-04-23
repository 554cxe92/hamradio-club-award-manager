<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use App\Services\Backup\EventBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EventBackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private EventBackupService $backupService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupService = new EventBackupService();
    }

    public function test_export_creates_valid_zip_file(): void
    {
        // Create test event with related data
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $user = User::factory()->create(['role' => 'operator']);
        $profile = Profile::create(['user_id' => $user->id, 'callsign' => 'HB9ABC']);
        
        EventUploader::create(['event_id' => $event->id, 'user_id' => $user->id]);
        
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

        // Export the event
        $zipPath = $this->backupService->export($event->id);
        
        // Verify zip file was created
        $this->assertFileExists($zipPath);
        
        // Verify zip contains expected files
        $zip = new \ZipArchive();
        $zip->open($zipPath);
        $fileList = array_map(fn($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();
        $this->assertContains('event.json', $fileList);
        $this->assertContains('uploaders.json', $fileList);
        $this->assertContains('qsos.json', $fileList);
        $this->assertContains('sessions.json', $fileList);
        $this->assertContains('manifest.json', $fileList);
        
        // Clean up
        File::delete($zipPath);
    }

    public function test_export_handles_missing_event_gracefully(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->backupService->export(999);
    }

    public function test_restore_with_new_event(): void
    {
        // Create a backup file first
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $user = User::factory()->create(['role' => 'operator']);
        $profile = Profile::create(['user_id' => $user->id, 'callsign' => 'HB9ABC']);
        
        EventUploader::create(['event_id' => $event->id, 'user_id' => $user->id]);
        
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

        // Export the event
        $zipPath = $this->backupService->export($event->id);
        
        // Create a new event with different slug to test restore
        $newEvent = Event::create([
            'slug'       => 'new-event',
            'callsign'   => 'HB9VC/26',
            'name'       => 'New Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);
        
        // Restore the backup (should fail due to slug conflict)
        $this->expectException(\RuntimeException::class);
        $this->backupService->restore($zipPath, false);
        
        // Clean up
        File::delete($zipPath);
    }

    public function test_restore_with_force_replace(): void
    {
        // Create a backup file first
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC/25',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $user = User::factory()->create(['role' => 'operator']);
        $profile = Profile::create(['user_id' => $user->id, 'callsign' => 'HB9ABC']);
        
        EventUploader::create(['event_id' => $event->id, 'user_id' => $user->id]);
        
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

        // Export the event
        $zipPath = $this->backupService->export($event->id);
        
        // Restore with force replace
        $result = $this->backupService->restore($zipPath, true);
        
        // Verify restore result
        $this->assertArrayHasKey('event_slug', $result);
        $this->assertArrayHasKey('replaced', $result);
        $this->assertArrayHasKey('uploaders', $result);
        $this->assertArrayHasKey('logs_imported', $result);
        $this->assertArrayHasKey('sessions_imported', $result);
        
        // Clean up
        File::delete($zipPath);
    }
}
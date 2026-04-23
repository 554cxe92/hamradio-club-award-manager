<?php

namespace Tests\Unit;

use App\Services\Backup\FullBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FullBackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private FullBackupService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FullBackupService();
    }

    public function test_export_creates_valid_zip_file(): void
    {
        $zipPath = $this->service->export();

        $this->assertFileExists($zipPath);

        $zip = new \ZipArchive();
        $zip->open($zipPath);
        $fileList = array_map(fn($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();

        $this->assertContains('manifest.json', $fileList);
        $this->assertContains('database.sql', $fileList);

        File::delete($zipPath);
    }

    public function test_export_manifest_has_correct_scope(): void
    {
        $zipPath = $this->service->export();

        $zip = new \ZipArchive();
        $zip->open($zipPath);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $zip->close();

        $this->assertEquals('full', $manifest['scope']);
        $this->assertEquals(1, $manifest['version']);
        $this->assertArrayHasKey('created_at', $manifest);

        File::delete($zipPath);
    }

    public function test_restore_throws_on_missing_database_sql(): void
    {
        $zipPath = $this->makeZip('test_no_db.zip', [
            'uploads/placeholder' => '',
            'config/placeholder'  => '',
            'manifest.json'       => json_encode(['scope' => 'full']),
        ]);

        $this->expectException(\RuntimeException::class);

        try {
            $this->service->restore($zipPath);
        } finally {
            File::delete($zipPath);
        }
    }

    public function test_restore_throws_on_missing_uploads_directory(): void
    {
        $zipPath = $this->makeZip('test_no_uploads.zip', [
            'database.sql'       => '-- test',
            'config/placeholder' => '',
            'manifest.json'      => json_encode(['scope' => 'full']),
        ]);

        $this->expectException(\RuntimeException::class);

        try {
            $this->service->restore($zipPath);
        } finally {
            File::delete($zipPath);
        }
    }

    public function test_restore_throws_on_missing_config_directory(): void
    {
        $zipPath = $this->makeZip('test_no_config.zip', [
            'database.sql'        => '-- test',
            'uploads/placeholder' => '',
            'manifest.json'       => json_encode(['scope' => 'full']),
        ]);

        $this->expectException(\RuntimeException::class);

        try {
            $this->service->restore($zipPath);
        } finally {
            File::delete($zipPath);
        }
    }

    public function test_restore_throws_on_nonexistent_file(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->service->restore('/tmp/does-not-exist-' . time() . '.zip');
    }

    public function test_restore_returns_summary_with_correct_scope(): void
    {
        $zipPath = $this->makeValidZip();

        $result = $this->service->restore($zipPath);

        $this->assertEquals('full', $result['scope']);
        $this->assertTrue($result['database_restored']);
        $this->assertTrue($result['uploads_restored']);

        File::delete($zipPath);
        $this->cleanUpTestUploads();
    }

    public function test_restore_restores_uploads_to_disk(): void
    {
        $zipPath = $this->makeValidZip(['uploads/restore-marker.txt' => 'restore-test-content']);

        $this->service->restore($zipPath);

        $this->assertFileExists(storage_path('app/uploads/restore-marker.txt'));
        $this->assertEquals('restore-test-content', file_get_contents(storage_path('app/uploads/restore-marker.txt')));

        File::delete($zipPath);
        $this->cleanUpTestUploads();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function makeZip(string $name, array $files): string
    {
        $path = storage_path('app/backups/' . $name);
        $zip  = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();
        return $path;
    }

    private function makeValidZip(array $extra = []): string
    {
        return $this->makeZip('test_valid_full.zip', array_merge([
            'database.sql'        => '-- minimal test dump',
            'uploads/placeholder' => '',
            'config/placeholder'  => '',
            'manifest.json'       => json_encode(['scope' => 'full', 'version' => 1]),
        ], $extra));
    }

    private function cleanUpTestUploads(): void
    {
        $dir = storage_path('app/uploads');
        if (File::exists($dir)) {
            File::deleteDirectory($dir);
        }
    }
}

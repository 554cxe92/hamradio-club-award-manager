<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Backup\EventBackupService;
use App\Services\Backup\UsersBackupService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use ZipArchive;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    protected $backupDirectory;

    /** @var string[] paths to delete after the zip is closed */
    protected array $pendingCleanup = [];

    public function __construct()
    {
        $this->backupDirectory = storage_path('app/backups');
        if (!File::exists($this->backupDirectory)) {
            File::makeDirectory($this->backupDirectory, 0755, true);
        }
    }

    public function index()
    {
        $backups = $this->getBackups();
        return view('admin.backup.index', compact('backups'));
    }

    public function list(): JsonResponse
    {
        return response()->json(['backups' => $this->getBackups()]);
    }

    public function create(Request $request)
    {
        $this->pendingCleanup = [];
        $backupPath = null;

        try {
            $timestamp = date('Y-m-d_H-i-s');
            $filename = "hb9vc_backup_{$timestamp}.zip";
            $backupPath = $this->backupDirectory . '/' . $filename;

            // Create a zip archive
            $zip = new ZipArchive();
            if ($zip->open($backupPath, ZipArchive::CREATE) !== TRUE) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to create backup archive'
                ], 500);
            }

            // Add database dump
            $this->addDatabaseDump($zip);

            // Add uploads directory
            $this->addUploadsDirectory($zip);

            // Add config files
            $this->addConfigFiles($zip);

            // Manifest (so scope detection works cleanly on restore)
            $zip->addFromString('manifest.json', json_encode([
                'scope'      => 'full',
                'version'    => 1,
                'created_at' => now()->toIso8601String(),
            ], JSON_PRETTY_PRINT));

            $zip->close();

            // Files referenced by addFile() are only read on close(); delete now.
            foreach ($this->pendingCleanup as $path) {
                @unlink($path);
            }
            $this->pendingCleanup = [];

            return response()->json([
                'success' => true,
                'message' => 'Backup created successfully',
                'filename' => $filename
            ]);
        } catch (\Exception $e) {
            \Log::error('Backup creation failed', ['error' => $e->getMessage()]);
            // Discard the half-written zip and any temp files
            if ($backupPath && File::exists($backupPath)) {
                @unlink($backupPath);
            }
            foreach ($this->pendingCleanup as $path) {
                @unlink($path);
            }
            $this->pendingCleanup = [];

            return response()->json([
                'success' => false,
                'message' => 'Backup creation failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Accept a zip uploaded from the admin's browser, store it in the backups
     * directory, then hand off to the existing restore() flow. This lets an
     * admin restore from a backup that was downloaded earlier (e.g. from a
     * different environment) without having to SSH/FTP the file onto the
     * server manually.
     */
    public function restoreFromUpload(Request $request)
    {
        $request->validate([
            // max is in KB → 2 GB. Actual limit is also bound by PHP's
            // upload_max_filesize / post_max_size and nginx client_max_body_size.
            'backup' => 'required|file|mimes:zip|max:2097152',
        ]);

        try {
            $uploaded = $request->file('backup');
            $origName = $uploaded->getClientOriginalName();

            // Sanitize to prevent path traversal / odd characters
            $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($origName));
            if ($safe === '' || ! str_ends_with(strtolower($safe), '.zip')) {
                $safe = 'uploaded_' . date('Y-m-d_H-i-s') . '.zip';
            }

            // Avoid overwriting an existing backup with the same filename
            if (File::exists($this->backupDirectory . '/' . $safe)) {
                $safe = 'uploaded_' . date('Y-m-d_H-i-s') . '_' . $safe;
            }

            $uploaded->move($this->backupDirectory, $safe);

            // Reuse the existing restore flow (validates integrity, restores
            // DB + uploads, cleans up extract dir). The uploaded zip stays in
            // the backups directory so it shows up in the list and can be
            // re-restored / deleted via the normal UI.
            return $this->restore($request, $safe);
        } catch (\Exception $e) {
            \Log::error('Backup upload-restore failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Upload-restore failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function restore(Request $request, $filename)
    {
        try {
            $filePath = $this->backupDirectory . '/' . $filename;

            if (! File::exists($filePath)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Backup file not found',
                ], 404);
            }

            // Detect scope from manifest.json inside the zip (if present).
            // Legacy full backups don't have a manifest → scope=full.
            $scope = $this->detectScope($filePath);

            if ($scope === 'users') {
                $summary = app(UsersBackupService::class)->restore($filePath);
                return response()->json([
                    'success' => true,
                    'scope'   => 'users',
                    'message' => 'Users backup restored',
                    'summary' => $summary,
                ]);
            }

            if ($scope === 'event') {
                $force = $request->boolean('force');
                $summary = app(EventBackupService::class)->restore($filePath, $force);
                return response()->json([
                    'success' => true,
                    'scope'   => 'event',
                    'message' => 'Event backup restored',
                    'summary' => $summary,
                ]);
            }

            // Full backup (legacy path: DB dump + uploads + config)
            return $this->restoreFullBackup($filePath);
        } catch (\Exception $e) {
            \Log::error('Backup restore failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Restore failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Legacy full-backup restore (DB dump + uploads dir). Kept inline so the
     * existing endpoint behavior is unchanged for scope=full archives.
     */
    protected function restoreFullBackup(string $filePath): JsonResponse
    {
        $extractPath = $this->backupDirectory . '/extract_' . time();
        File::makeDirectory($extractPath, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== TRUE) {
            File::deleteDirectory($extractPath);
            return response()->json([
                'success' => false,
                'message' => 'Failed to extract backup archive',
            ], 500);
        }
        $zip->extractTo($extractPath);
        $zip->close();

        if (! $this->validateBackupIntegrity($extractPath)) {
            File::deleteDirectory($extractPath);
            return response()->json([
                'success' => false,
                'message' => 'Backup integrity check failed',
            ], 400);
        }

        $this->restoreDatabase($extractPath);
        $this->restoreUploads($extractPath);

        // NOTE: config/ is intentionally NOT restored. Config files are
        // code and must come from git + .env on deployment; restoring
        // an old snapshot can break DB credentials, drop newly added
        // package config, or revert version-upgrade changes. The
        // config/ dir is still included in the backup zip for
        // reference/debugging.

        File::deleteDirectory($extractPath);

        return response()->json([
            'success' => true,
            'scope'   => 'full',
            'message' => 'Backup restored successfully',
        ]);
    }

    /** Peek at manifest.json inside a backup zip to determine its scope. */
    protected function detectScope(string $zipPath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return 'full';
        }
        $raw = $zip->getFromName('manifest.json');
        $zip->close();

        if (! $raw) {
            return 'full'; // legacy archives with no manifest
        }
        $manifest = json_decode($raw, true);
        return $manifest['scope'] ?? 'full';
    }

    // ── Users backup ────────────────────────────────────────────────────────

    public function createUsersBackup(Request $request): JsonResponse
    {
        try {
            $zipPath = app(UsersBackupService::class)->export();
            return response()->json([
                'success'  => true,
                'message'  => 'Users backup created',
                'filename' => basename($zipPath),
            ]);
        } catch (\Exception $e) {
            \Log::error('Users backup creation failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Users backup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ── Event backup ────────────────────────────────────────────────────────

    public function createEventBackup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event_id' => 'required|integer|exists:events,id',
        ]);

        try {
            $zipPath = app(EventBackupService::class)->export((int) $data['event_id']);
            return response()->json([
                'success'  => true,
                'message'  => 'Event backup created',
                'filename' => basename($zipPath),
            ]);
        } catch (\Exception $e) {
            \Log::error('Event backup creation failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Event backup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /** Events list for the dropdown in the backup tab. */
    public function eventsList(): JsonResponse
    {
        $events = Event::orderBy('start_date', 'desc')
            ->get(['id', 'slug', 'name', 'callsign', 'start_date', 'end_date']);
        return response()->json(['events' => $events]);
    }

    public function download($filename)
    {
        $filePath = $this->backupDirectory . '/' . $filename;
        
        if (!File::exists($filePath)) {
            return response()->json([
                'success' => false,
                'message' => 'Backup file not found'
            ], 404);
        }
        
        return response()->download($filePath);
    }

    public function delete($filename)
    {
        $filePath = $this->backupDirectory . '/' . $filename;
        
        if (File::exists($filePath)) {
            File::delete($filePath);
            return response()->json([
                'success' => true,
                'message' => 'Backup deleted successfully'
            ]);
        }
        
        return response()->json([
            'success' => false,
            'message' => 'Backup file not found'
        ], 404);
    }

    private function getBackups()
    {
        $backups = [];
        $files = File::files($this->backupDirectory);

        foreach ($files as $file) {
            if ($file->getExtension() === 'zip') {
                $backups[] = [
                    'filename' => $file->getFilename(),
                    'size' => $file->getSize(),
                    'created_at' => $file->getMTime(),
                    'created_at_formatted' => date('Y-m-d H:i:s', $file->getMTime()),
                    'scope' => $this->detectScope($file->getPathname()),
                ];
            }
        }

        // Sort by creation date (newest first)
        usort($backups, function ($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });

        return $backups;
    }

    private function addDatabaseDump(ZipArchive $zip)
    {
        $timestamp = date('Y-m-d_H-i-s');
        $dumpFile = $this->backupDirectory . "/dump_{$timestamp}.sql";

        // Read from config(), not env(), so it works with a cached config
        // (Plesk deploys run `artisan optimize` which caches config — after
        // that, env() at runtime returns null and falls back to defaults).
        $conn   = config('database.default');
        $dbHost = config("database.connections.{$conn}.host", '127.0.0.1');
        $dbPort = config("database.connections.{$conn}.port", '3306');
        $dbName = config("database.connections.{$conn}.database");
        $dbUser = config("database.connections.{$conn}.username");
        $dbPass = config("database.connections.{$conn}.password", '');

        // Stream mysqldump output directly to the dump file (avoids buffering
        // the entire SQL in PHP memory) and pass the password via MYSQL_PWD
        // so it is not visible in `ps` / argv and handles special characters.
        $handle = fopen($dumpFile, 'w');
        if ($handle === false) {
            throw new \Exception("Cannot open dump file for writing: {$dumpFile}");
        }

        $process = new \Symfony\Component\Process\Process([
            'mysqldump',
            "--host={$dbHost}",
            "--port={$dbPort}",
            "--user={$dbUser}",
            '--single-transaction',
            '--routines',
            '--triggers',
            $dbName,
        ], null, ['MYSQL_PWD' => $dbPass]);
        $process->setTimeout(300);

        try {
            $process->run(function ($type, $buffer) use ($handle) {
                if ($type === \Symfony\Component\Process\Process::OUT) {
                    fwrite($handle, $buffer);
                }
            });
        } finally {
            fclose($handle);
        }

        if (! $process->isSuccessful()) {
            @unlink($dumpFile);
            $err = trim($process->getErrorOutput()) ?: 'mysqldump exited with code ' . $process->getExitCode();
            throw new \Exception("Database dump failed: {$err}");
        }

        $zip->addFile($dumpFile, 'database.sql');
        // NOTE: dump file is deleted after the zip is closed — see create()
        $this->pendingCleanup[] = $dumpFile;
    }

    private function addUploadsDirectory(ZipArchive $zip)
    {
        $uploadsPath = storage_path('app/uploads');
        
        if (File::exists($uploadsPath)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($uploadsPath, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                $relativePath = str_replace($uploadsPath, 'uploads', $file->getPathname());
                if ($file->isFile()) {
                    $zip->addFile($file->getPathname(), $relativePath);
                }
            }
        }
    }

    private function addConfigFiles(ZipArchive $zip)
    {
        $configPath = base_path('config');
        
        if (File::exists($configPath)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($configPath, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $relativePath = str_replace($configPath, 'config', $file->getPathname());
                    $zip->addFile($file->getPathname(), $relativePath);
                }
            }
        }
    }

    private function validateBackupIntegrity($extractPath)
    {
        // Check that required files exist
        $requiredFiles = [
            'database.sql',
            'uploads',
            'config'
        ];
        
        foreach ($requiredFiles as $file) {
            if (!File::exists($extractPath . '/' . $file)) {
                \Log::error("Backup validation failed: Missing required file or directory", ['file' => $file]);
                return false;
            }
        }
        
        return true;
    }

    private function restoreDatabase($extractPath)
    {
        $dumpFile = $extractPath . '/database.sql';

        if (!File::exists($dumpFile)) {
            throw new \Exception('Backup archive has no database.sql — cannot restore');
        }

        // See addDatabaseDump() — same reason for config() over env().
        $conn   = config('database.default');
        $dbHost = config("database.connections.{$conn}.host", '127.0.0.1');
        $dbPort = config("database.connections.{$conn}.port", '3306');
        $dbName = config("database.connections.{$conn}.database");
        $dbUser = config("database.connections.{$conn}.username");
        $dbPass = config("database.connections.{$conn}.password", '');

        // Stream the dump file into the mysql client's stdin (Process does not
        // invoke a shell, so "< file" redirection does not work as an argv
        // element). Password is passed via MYSQL_PWD.
        $handle = fopen($dumpFile, 'r');
        if ($handle === false) {
            throw new \Exception("Cannot open dump file for reading: {$dumpFile}");
        }

        $process = new \Symfony\Component\Process\Process([
            'mysql',
            "--host={$dbHost}",
            "--port={$dbPort}",
            "--user={$dbUser}",
            $dbName,
        ], null, ['MYSQL_PWD' => $dbPass]);
        $process->setTimeout(300);
        $process->setInput($handle);
        $process->run();
        fclose($handle);

        if (!$process->isSuccessful()) {
            $err = trim($process->getErrorOutput()) ?: 'mysql exited with code ' . $process->getExitCode();
            throw new \Exception("Database restore failed: {$err}");
        }
    }

    private function restoreUploads($extractPath)
    {
        $extractedUploadsPath = $extractPath . '/uploads';

        if (!File::exists($extractedUploadsPath)) {
            return;
        }

        $uploadsPath = storage_path('app/uploads');

        if (File::exists($uploadsPath)) {
            File::deleteDirectory($uploadsPath);
        }

        File::copyDirectory($extractedUploadsPath, $uploadsPath);
    }
}
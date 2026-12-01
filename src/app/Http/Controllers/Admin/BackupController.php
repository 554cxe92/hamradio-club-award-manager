<?php

namespace App\Http\Controllers\Admin;

use App\Support\UserFacingError;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Backup\EventBackupService;
use App\Services\Backup\FullBackupService;
use App\Services\Backup\UsersBackupService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use ZipArchive;

class BackupController extends Controller
{
    protected string $backupDirectory;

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
        try {
            $zipPath = app(FullBackupService::class)->export();
            return response()->json([
                'success'  => true,
                'message'  => 'Backup created successfully',
                'filename' => basename($zipPath),
            ]);
        } catch (\Exception $e) {
            \Log::error('Backup creation failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Backup creation failed: ' . UserFacingError::message($e, 'see the application log.', report: false),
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
            \Log::error('Backup upload-restore failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Upload-restore failed: ' . UserFacingError::message($e, 'see the application log.', report: false),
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

            // Full backup: DB dump + uploads + config
            app(FullBackupService::class)->restore($filePath);
            return response()->json([
                'success' => true,
                'scope'   => 'full',
                'message' => 'Backup restored successfully',
            ]);
        } catch (\Exception $e) {
            \Log::error('Backup restore failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Restore failed: ' . UserFacingError::message($e, 'see the application log.', report: false),
            ], 500);
        }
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
            \Log::error('Users backup creation failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Users backup failed: ' . UserFacingError::message($e, 'see the application log.', report: false),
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
            \Log::error('Event backup creation failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Event backup failed: ' . UserFacingError::message($e, 'see the application log.', report: false),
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

}
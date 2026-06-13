<?php

namespace App\Services\Backup;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\SwlEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Exports and restores a scoped backup of users + their QSOs + on-air
 * sessions. Events are referenced by slug; users by callsign. The resulting
 * archive is migration-tolerant (JSON, not a SQL dump) and safe to move
 * between environments.
 *
 * Restore semantics:
 *   - Match users by callsign. If the callsign exists, that user's existing
 *     QsoLogs (and their Qsos + SwlEntries, OperatorSessions) are DELETED
 *     and the ones from the backup are re-inserted. The user row itself is
 *     kept intact (to preserve password, role, etc. on the target system if
 *     they differ).
 *   - If a callsign doesn't exist, create User + Profile from the backup.
 *   - If a log/session references an event slug that doesn't exist on the
 *     target, SKIP that row and emit a warning in the summary.
 */
class UsersBackupService
{
    protected const SCOPE = 'users';
    protected const VERSION = 1;

    protected string $backupDir;

    public function __construct()
    {
        $this->backupDir = storage_path('app/backups');
        if (! File::exists($this->backupDir)) {
            File::makeDirectory($this->backupDir, 0755, true);
        }
    }

    /**
     * Export all users (+ profile + QSOs + on-air sessions) to a zip.
     *
     * @return string absolute path to the created zip file
     */
    public function export(): string
    {
        $timestamp = date('Y-m-d_H-i-s');
        $prefix    = \Illuminate\Support\Str::slug(config('club.callsign', 'club'), '-');
        $filename  = "{$prefix}_users_{$timestamp}.zip";
        $zipPath   = $this->backupDir . '/' . $filename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Failed to create archive: {$zipPath}");
        }

        try {
            // ── users.json ──────────────────────────────────────────────────
            $users = [];
            User::with('profile')->get()->each(function (User $u) use (&$users) {
                if (! $u->profile) {
                    return; // shouldn't happen but skip orphans
                }
                $users[] = [
                    'user' => [
                        'name'                 => $u->name,
                        'email'                => $u->email,
                        'password'             => $u->getRawOriginal('password'),
                        'role'                 => $u->role,
                        'must_change_password' => (bool) $u->must_change_password,
                        'email_verified_at'    => optional($u->email_verified_at)->toIso8601String(),
                        'created_at'           => optional($u->created_at)->toIso8601String(),
                    ],
                    'profile' => [
                        'callsign' => $u->profile->callsign,
                    ],
                ];
            });
            $zip->addFromString('users.json', $this->encodeJson($users));

            // ── qsos.json ───────────────────────────────────────────────────
            // Include the referenced ADIF raw files too, under uploads/adif/.
            // We key logs by the user callsign + event slug (strings), so
            // restore can look up the correct profile_id/event_id on target.
            $logs = [];
            $adifFilesAdded = [];
            QsoLog::with([
                'profile:id,user_id,callsign',
                'event:id,slug',
                'qsos.swlEntries',
            ])->chunk(50, function ($chunk) use (&$logs, &$adifFilesAdded, $zip) {
                foreach ($chunk as $log) {
                    if (! $log->profile || ! $log->event) {
                        continue;
                    }
                    $logs[] = [
                        'callsign'   => $log->profile->callsign,
                        'event_slug' => $log->event->slug,
                        'log' => [
                            'filename'       => $log->filename,
                            'storage_path'   => $log->storage_path,
                            'uploaded_at'    => optional($log->uploaded_at)->toIso8601String(),
                            'lotw_synced_at' => optional($log->lotw_synced_at)->toIso8601String(),
                        ],
                        'qsos' => $log->qsos->map(fn(Qso $q) => [
                            'fields' => $q->only($q->getFillable()),
                            'swl_entries' => $q->swlEntries->map(
                                fn(SwlEntry $s) => $s->only($s->getFillable())
                            )->values()->all(),
                        ])->values()->all(),
                    ];

                    // Add raw ADIF file if it exists on disk
                    if ($log->storage_path) {
                        $absPath = storage_path('app/uploads/' . $log->storage_path);
                        if (File::exists($absPath) && ! isset($adifFilesAdded[$log->storage_path])) {
                            $zip->addFile($absPath, 'uploads/adif/' . $log->storage_path);
                            $adifFilesAdded[$log->storage_path] = true;
                        }
                    }
                }
            });
            $zip->addFromString('qsos.json', $this->encodeJson($logs));

            // ── sessions.json ───────────────────────────────────────────────
            $sessions = [];
            OperatorSession::with([
                'user.profile:id,user_id,callsign',
                'event:id,slug',
            ])->chunk(200, function ($chunk) use (&$sessions) {
                foreach ($chunk as $s) {
                    if (! $s->user || ! $s->user->profile || ! $s->event) {
                        continue;
                    }
                    $sessions[] = [
                        'callsign'   => $s->user->profile->callsign,
                        'event_slug' => $s->event->slug,
                        'session' => [
                            'operator_callsign' => $s->operator_callsign,
                            'band'              => $s->band,
                            'mode'              => $s->mode,
                            'gridsquare'        => $s->gridsquare,
                            'started_at'        => optional($s->started_at)->toIso8601String(),
                            'ended_at'          => optional($s->ended_at)->toIso8601String(),
                        ],
                    ];
                }
            });
            $zip->addFromString('sessions.json', $this->encodeJson($sessions));

            // ── manifest.json ───────────────────────────────────────────────
            $zip->addFromString('manifest.json', $this->encodeJson([
                'scope'      => self::SCOPE,
                'version'    => self::VERSION,
                'created_at' => now()->toIso8601String(),
                'counts'     => [
                    'users'    => count($users),
                    'logs'     => count($logs),
                    'sessions' => count($sessions),
                ],
            ]));
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    /**
     * Restore a users backup from a zip file.
     *
     * @return array{users_created:int,users_replaced:int,logs_imported:int,qsos_imported:int,sessions_imported:int,skipped_logs:int,skipped_sessions:int,warnings:string[]}
     */
    public function restore(string $zipPath): array
    {
        if (! File::exists($zipPath)) {
            throw new \RuntimeException("Backup file not found: {$zipPath}");
        }

        $extractDir = $this->backupDir . '/extract_users_' . time();
        File::makeDirectory($extractDir, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            File::deleteDirectory($extractDir);
            throw new \RuntimeException("Failed to open archive: {$zipPath}");
        }
        $zip->extractTo($extractDir);
        $zip->close();

        try {
            $manifest = $this->readJsonFile($extractDir . '/manifest.json');
            if (($manifest['scope'] ?? null) !== self::SCOPE) {
                throw new \RuntimeException("Archive is not a users backup (scope=" . ($manifest['scope'] ?? 'unknown') . ")");
            }

            $users    = $this->readJsonFile($extractDir . '/users.json');
            $logs     = $this->readJsonFile($extractDir . '/qsos.json');
            $sessions = $this->readJsonFile($extractDir . '/sessions.json');

            $summary = [
                'users_created'     => 0,
                'users_replaced'    => 0,
                'logs_imported'     => 0,
                'qsos_imported'     => 0,
                'sessions_imported' => 0,
                'skipped_logs'      => 0,
                'skipped_sessions'  => 0,
                'warnings'          => [],
            ];

            // Build event slug → id lookup (read-only, outside the tx)
            $eventSlugToId = Event::pluck('id', 'slug')->all();

            DB::transaction(function () use ($users, $logs, $sessions, $eventSlugToId, $extractDir, &$summary) {
                // ── Users ────────────────────────────────────────────────
                // callsign → profile_id mapping for subsequent log import
                $callsignToProfileId = [];

                foreach ($users as $entry) {
                    $callsign = strtoupper($entry['profile']['callsign']);
                    $profile = Profile::where('callsign', $callsign)->first();

                    if ($profile) {
                        // Existing user: keep User row, wipe QSOs + sessions.
                        // QsoLogs cascade to Qsos + SwlEntries.
                        QsoLog::where('profile_id', $profile->id)->delete();
                        OperatorSession::where('user_id', $profile->user_id)->delete();
                        $summary['users_replaced']++;
                        $callsignToProfileId[$callsign] = $profile->id;
                    } else {
                        // New user: create User + Profile with the exported
                        // password hash so logins from the source env still
                        // work on the target.
                        $user = new User();
                        $user->name = $entry['user']['name'] ?? null;
                        $user->email = $entry['user']['email'] ?? null;
                        $user->role = $entry['user']['role'] ?? 'operator';
                        $user->must_change_password = (bool) ($entry['user']['must_change_password'] ?? false);
                        // setRawAttributes would be cleaner, but we want the
                        // User fillable-guard respected except for the hash.
                        $user->forceFill([
                            'password' => $entry['user']['password'] ?? null,
                        ]);
                        $user->save();

                        $profile = new Profile();
                        $profile->user_id = $user->id;
                        $profile->callsign = $callsign;
                        $profile->save();

                        $summary['users_created']++;
                        $callsignToProfileId[$callsign] = $profile->id;
                    }
                }

                // ── Logs / QSOs ──────────────────────────────────────────
                foreach ($logs as $logEntry) {
                    $callsign  = strtoupper($logEntry['callsign']);
                    $eventSlug = $logEntry['event_slug'];

                    $profileId = $callsignToProfileId[$callsign] ?? null;
                    $eventId   = $eventSlugToId[$eventSlug] ?? null;

                    if (! $profileId || ! $eventId) {
                        $summary['skipped_logs']++;
                        if (! $eventId) {
                            $summary['warnings'][] = "Skipped log for {$callsign}: event slug '{$eventSlug}' not found on target.";
                        }
                        continue;
                    }

                    $log = QsoLog::create([
                        'profile_id'     => $profileId,
                        'event_id'       => $eventId,
                        'filename'       => $logEntry['log']['filename'] ?? null,
                        'storage_path'   => $logEntry['log']['storage_path'] ?? null,
                        'uploaded_at'    => $logEntry['log']['uploaded_at'] ?? null,
                        'lotw_synced_at' => $logEntry['log']['lotw_synced_at'] ?? null,
                    ]);

                    foreach ($logEntry['qsos'] as $qsoEntry) {
                        $qso = Qso::create(array_merge(
                            $qsoEntry['fields'] ?? [],
                            ['log_id' => $log->id],
                        ));
                        $summary['qsos_imported']++;

                        foreach ($qsoEntry['swl_entries'] ?? [] as $swlEntry) {
                            SwlEntry::create(array_merge($swlEntry, ['qso_id' => $qso->id]));
                        }
                    }

                    // Copy ADIF raw file back to storage/app/uploads/
                    $storagePath = $logEntry['log']['storage_path'] ?? null;
                    if ($storagePath) {
                        $src = $extractDir . '/uploads/adif/' . $storagePath;
                        $dst = storage_path('app/uploads/' . $storagePath);
                        if (File::exists($src)) {
                            File::ensureDirectoryExists(dirname($dst));
                            File::copy($src, $dst);
                        }
                    }
                    $summary['logs_imported']++;
                }

                // ── Sessions ─────────────────────────────────────────────
                foreach ($sessions as $s) {
                    $callsign  = strtoupper($s['callsign']);
                    $eventSlug = $s['event_slug'];

                    $profileId = $callsignToProfileId[$callsign] ?? null;
                    $eventId   = $eventSlugToId[$eventSlug] ?? null;

                    if (! $profileId || ! $eventId) {
                        $summary['skipped_sessions']++;
                        continue;
                    }

                    // Resolve user_id from profile_id
                    $userId = Profile::where('id', $profileId)->value('user_id');
                    if (! $userId) {
                        $summary['skipped_sessions']++;
                        continue;
                    }

                    OperatorSession::create(array_merge(
                        $s['session'] ?? [],
                        ['event_id' => $eventId, 'user_id' => $userId],
                    ));
                    $summary['sessions_imported']++;
                }
            });

            return $summary;
        } finally {
            File::deleteDirectory($extractDir);
        }
    }

    protected function encodeJson(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function readJsonFile(string $path): array
    {
        if (! File::exists($path)) {
            throw new \RuntimeException("Missing file in archive: " . basename($path));
        }
        $data = json_decode(File::get($path), true);
        if (! is_array($data)) {
            throw new \RuntimeException("Invalid JSON in archive file: " . basename($path));
        }
        return $data;
    }
}

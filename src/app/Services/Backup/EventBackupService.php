<?php

namespace App\Services\Backup;

use App\Models\ActivityReservation;
use App\Models\AwardRecord;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\SwlEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Exports and restores a single event with all its related data: uploaders,
 * reservations, awards, logs (+QSOs+SWL), on-air sessions, diploma template
 * PDF, generated diploma PDFs, raw ADIF files.
 *
 * Restore semantics:
 *   - Match event by slug. If slug exists and $force=false, REFUSE (return
 *     conflict error). If $force=true, delete the existing event first
 *     (cascades to all children).
 *   - Operators (users) referenced by callsign are NOT auto-created. If a
 *     callsign doesn't exist on target, the referring row (uploader /
 *     reservation / log / session / award) is SKIPPED and a warning is
 *     emitted. Use the users backup to migrate operators first.
 */
class EventBackupService
{
    protected const SCOPE = 'event';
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
     * Export a single event to a zip.
     *
     * @return string absolute path to the created zip file
     */
    public function export(int $eventId): string
    {
        $event = Event::with([
            'uploaders.user.profile:id,user_id,callsign',
            'reservations.user.profile:id,user_id,callsign',
            'awardRecords',
            'logs.profile:id,user_id,callsign',
            'logs.qsos.swlEntries',
            'operatorSessions.user.profile:id,user_id,callsign',
        ])->findOrFail($eventId);

        $slug = $event->slug;
        $timestamp = date('Y-m-d_H-i-s');
        $safeSlug = Str::slug($slug);
        $prefix   = \Illuminate\Support\Str::slug(config('club.callsign', 'club'), '-');
        $filename = "{$prefix}_event_{$safeSlug}_{$timestamp}.zip";
        $zipPath  = $this->backupDir . '/' . $filename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Failed to create archive: {$zipPath}");
        }

        try {
            // ── event.json (raw attrs to preserve JSON columns verbatim) ──
            $eventRow = $event->getAttributes();
            // Drop the primary key — slug is what we match on
            unset($eventRow['id']);
            $zip->addFromString('event.json', $this->encodeJson($eventRow));

            // ── uploaders.json ─────────────────────────────────────────────
            $uploaders = $event->uploaders
                ->filter(fn($u) => $u->user && $u->user->profile)
                ->map(fn($u) => ['callsign' => $u->user->profile->callsign])
                ->values()->all();
            $zip->addFromString('uploaders.json', $this->encodeJson($uploaders));

            // ── reservations.json ──────────────────────────────────────────
            $reservations = $event->reservations
                ->filter(fn($r) => $r->user && $r->user->profile)
                ->map(fn(ActivityReservation $r) => [
                    'callsign'   => $r->user->profile->callsign,
                    'start_time' => optional($r->start_time)->toIso8601String(),
                    'end_time'   => optional($r->end_time)->toIso8601String(),
                ])->values()->all();
            $zip->addFromString('reservations.json', $this->encodeJson($reservations));

            // ── awards.json ────────────────────────────────────────────────
            $awards = $event->awardRecords->map(fn(AwardRecord $a) => [
                'callsign'  => $a->callsign,
                'award_no'  => $a->award_no,
                'mode'      => $a->mode,
                'issued_at' => optional($a->issued_at)->toIso8601String(),
                'pdf_path'  => $a->pdf_path,
            ])->values()->all();
            $zip->addFromString('awards.json', $this->encodeJson($awards));

            // ── qsos.json + raw ADIF files ────────────────────────────────
            $logs = [];
            $adifAdded = [];
            foreach ($event->logs as $log) {
                if (! $log->profile) {
                    continue;
                }
                $logs[] = [
                    'callsign' => $log->profile->callsign,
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

                if ($log->storage_path) {
                    $absPath = storage_path('app/uploads/' . $log->storage_path);
                    if (File::exists($absPath) && ! isset($adifAdded[$log->storage_path])) {
                        $zip->addFile($absPath, 'uploads/adif/' . $log->storage_path);
                        $adifAdded[$log->storage_path] = true;
                    }
                }
            }
            $zip->addFromString('qsos.json', $this->encodeJson($logs));

            // ── sessions.json ──────────────────────────────────────────────
            $sessions = $event->operatorSessions
                ->filter(fn($s) => $s->user && $s->user->profile)
                ->map(fn(OperatorSession $s) => [
                    'callsign' => $s->user->profile->callsign,
                    'session'  => [
                        'operator_callsign' => $s->operator_callsign,
                        'band'              => $s->band,
                        'mode'              => $s->mode,
                        'gridsquare'        => $s->gridsquare,
                        'started_at'        => optional($s->started_at)->toIso8601String(),
                        'ended_at'          => optional($s->ended_at)->toIso8601String(),
                    ],
                ])->values()->all();
            $zip->addFromString('sessions.json', $this->encodeJson($sessions));

            // ── diploma template PDF ───────────────────────────────────────
            if ($event->diploma_pdf_path) {
                $tplAbs = storage_path('app/uploads/' . $event->diploma_pdf_path);
                if (File::exists($tplAbs)) {
                    // Preserve path inside zip so restore can write it back
                    $zip->addFile($tplAbs, 'uploads/' . $event->diploma_pdf_path);
                }
            }

            // ── generated diploma PDFs ─────────────────────────────────────
            foreach ($event->awardRecords as $award) {
                if (! $award->pdf_path) continue;
                $pdfAbs = storage_path('app/uploads/' . $award->pdf_path);
                if (File::exists($pdfAbs)) {
                    $zip->addFile($pdfAbs, 'uploads/' . $award->pdf_path);
                }
            }

            // ── manifest.json ──────────────────────────────────────────────
            $zip->addFromString('manifest.json', $this->encodeJson([
                'scope'      => self::SCOPE,
                'version'    => self::VERSION,
                'event_slug' => $slug,
                'event_name' => $event->name,
                'created_at' => now()->toIso8601String(),
                'counts'     => [
                    'uploaders'    => count($uploaders),
                    'reservations' => count($reservations),
                    'awards'       => count($awards),
                    'logs'         => count($logs),
                    'sessions'     => count($sessions),
                ],
            ]));
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    /**
     * Restore an event backup from a zip.
     *
     * @return array{event_slug:string,replaced:bool,uploaders:int,reservations:int,awards:int,logs_imported:int,qsos_imported:int,sessions_imported:int,skipped:int,warnings:string[]}
     */
    public function restore(string $zipPath, bool $force = false): array
    {
        if (! File::exists($zipPath)) {
            throw new \RuntimeException("Backup file not found: {$zipPath}");
        }

        $extractDir = $this->backupDir . '/extract_event_' . time();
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
                throw new \RuntimeException("Archive is not an event backup (scope=" . ($manifest['scope'] ?? 'unknown') . ")");
            }

            $eventRow     = $this->readJsonFile($extractDir . '/event.json');
            $uploaders    = $this->readJsonFile($extractDir . '/uploaders.json');
            $reservations = $this->readJsonFile($extractDir . '/reservations.json');
            $awards       = $this->readJsonFile($extractDir . '/awards.json');
            $logs         = $this->readJsonFile($extractDir . '/qsos.json');
            $sessions     = $this->readJsonFile($extractDir . '/sessions.json');

            $slug = $eventRow['slug'] ?? $manifest['event_slug'] ?? null;
            if (! $slug) {
                throw new \RuntimeException('Event slug missing from archive');
            }

            $summary = [
                'event_slug'        => $slug,
                'replaced'          => false,
                'uploaders'         => 0,
                'reservations'      => 0,
                'awards'            => 0,
                'logs_imported'     => 0,
                'qsos_imported'     => 0,
                'sessions_imported' => 0,
                'skipped'           => 0,
                'warnings'          => [],
            ];

            $existing = Event::where('slug', $slug)->first();
            if ($existing && ! $force) {
                throw new \RuntimeException("Event '{$slug}' already exists. Enable 'Replace existing event' to overwrite.");
            }

            DB::transaction(function () use (
                $eventRow, $uploaders, $reservations, $awards, $logs, $sessions,
                $existing, $force, $extractDir, &$summary
            ) {
                if ($existing && $force) {
                    $existing->delete(); // cascades
                    $summary['replaced'] = true;
                }

                // ── Create event ───────────────────────────────────────────
                // Insert row directly to preserve JSON columns + timestamps
                // exactly as exported.
                $eventToInsert = $eventRow;
                unset($eventToInsert['id']);
                // Timestamps may have been stringified — Eloquent handles this
                $event = new Event();
                $event->forceFill($eventToInsert);
                $event->save();

                $callsignToUserId = Profile::pluck('user_id', 'callsign')->all();
                // callsigns are stored uppercase; normalize both sides
                $lookupUser = fn(string $cs) => $callsignToUserId[strtoupper($cs)] ?? null;
                $lookupProfile = function (string $cs) use (&$profileCache) {
                    $cs = strtoupper($cs);
                    if (! array_key_exists($cs, $profileCache ?? [])) {
                        $profileCache[$cs] = Profile::where('callsign', $cs)->value('id');
                    }
                    return $profileCache[$cs];
                };
                $profileCache = [];

                // ── Uploaders ──────────────────────────────────────────────
                foreach ($uploaders as $u) {
                    $userId = $lookupUser($u['callsign']);
                    if (! $userId) {
                        $summary['skipped']++;
                        $summary['warnings'][] = "Uploader skipped: callsign '{$u['callsign']}' not found.";
                        continue;
                    }
                    EventUploader::create(['event_id' => $event->id, 'user_id' => $userId]);
                    $summary['uploaders']++;
                }

                // ── Reservations ───────────────────────────────────────────
                foreach ($reservations as $r) {
                    $userId = $lookupUser($r['callsign']);
                    if (! $userId) {
                        $summary['skipped']++;
                        $summary['warnings'][] = "Reservation skipped: callsign '{$r['callsign']}' not found.";
                        continue;
                    }
                    ActivityReservation::create([
                        'event_id'   => $event->id,
                        'user_id'    => $userId,
                        'start_time' => $r['start_time'],
                        'end_time'   => $r['end_time'],
                    ]);
                    $summary['reservations']++;
                }

                // ── Awards ─────────────────────────────────────────────────
                foreach ($awards as $a) {
                    AwardRecord::create([
                        'event_id'  => $event->id,
                        'callsign'  => $a['callsign'],
                        'award_no'  => $a['award_no'],
                        'mode'      => $a['mode'] ?? null,
                        'issued_at' => $a['issued_at'] ?? null,
                        'pdf_path'  => $a['pdf_path'] ?? null,
                    ]);
                    $summary['awards']++;
                }

                // ── Logs / QSOs ────────────────────────────────────────────
                foreach ($logs as $logEntry) {
                    $profileId = $lookupProfile($logEntry['callsign']);
                    if (! $profileId) {
                        $summary['skipped']++;
                        $summary['warnings'][] = "Log skipped: callsign '{$logEntry['callsign']}' not found.";
                        continue;
                    }

                    $log = QsoLog::create([
                        'profile_id'     => $profileId,
                        'event_id'       => $event->id,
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

                        foreach ($qsoEntry['swl_entries'] ?? [] as $swl) {
                            SwlEntry::create(array_merge($swl, ['qso_id' => $qso->id]));
                        }
                    }

                    // Raw ADIF file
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

                // ── Sessions ───────────────────────────────────────────────
                foreach ($sessions as $s) {
                    $userId = $lookupUser($s['callsign']);
                    if (! $userId) {
                        $summary['skipped']++;
                        continue;
                    }
                    OperatorSession::create(array_merge(
                        $s['session'] ?? [],
                        ['event_id' => $event->id, 'user_id' => $userId],
                    ));
                    $summary['sessions_imported']++;
                }

                // ── Diploma template + generated PDFs ──────────────────────
                if (! empty($eventRow['diploma_pdf_path'])) {
                    $src = $extractDir . '/uploads/' . $eventRow['diploma_pdf_path'];
                    $dst = storage_path('app/uploads/' . $eventRow['diploma_pdf_path']);
                    if (File::exists($src)) {
                        File::ensureDirectoryExists(dirname($dst));
                        File::copy($src, $dst);
                    }
                }
                foreach ($awards as $a) {
                    if (empty($a['pdf_path'])) continue;
                    $src = $extractDir . '/uploads/' . $a['pdf_path'];
                    $dst = storage_path('app/uploads/' . $a['pdf_path']);
                    if (File::exists($src)) {
                        File::ensureDirectoryExists(dirname($dst));
                        File::copy($src, $dst);
                    }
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

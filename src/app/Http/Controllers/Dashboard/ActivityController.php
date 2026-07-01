<?php

/**
 * HAM Radio Club Award Manager
 * Copyright (C) 2026 Christian Ioiart (HB9HWY)
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. See the LICENSE file in the project root for details.
 */

namespace App\Http\Controllers\Dashboard;

use App\Helpers\DxccHelper;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\SwlEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $user   = $request->user();
        $events = $this->allowedEvents($user);
        $users  = $this->allowedUsers($user, $events->pluck('id')->toArray());

        $now = now();
        $sessionsEventOptions = $events->map(function ($ev) use ($now) {
            $status = $ev->start_date->lte($now) && !$ev->end_date->lt($now)
                ? 'running'
                : ($ev->end_date->lt($now) ? 'ended' : 'planned');
            return ['id' => $ev->id, 'callsign' => $ev->callsign, 'name' => $ev->name, 'status' => $status];
        })->filter(fn($ev) => $ev['status'] !== 'planned')->values();

        $sessionsDefaultIds = $events
            ->filter(fn($ev) => $ev->start_date->lte($now) && !$ev->end_date->lt($now))
            ->pluck('id')
            ->values();

        $isAdmin = $user->isAdmin();

        return view('dashboard.activity', compact(
            'events', 'users', 'sessionsEventOptions', 'sessionsDefaultIds', 'isAdmin'
        ));
    }

    public function bandModeStats(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $qsoTable = (new Qso())->getTable();
        $logTable = (new QsoLog())->getTable();

        $query = Qso::from($qsoTable)
            ->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
            ->whereIn("{$logTable}.event_id", $allowedIds);

        if ($request->filled('event_id') && in_array((int) $request->event_id, $allowedIds)) {
            $query->where("{$logTable}.event_id", $request->integer('event_id'));
        }

        $qsos = $query
            ->selectRaw("{$qsoTable}.band, {$qsoTable}.mode, count(*) as count")
            ->groupBy("{$qsoTable}.band", "{$qsoTable}.mode")
            ->orderBy("{$qsoTable}.band")
            ->orderBy("{$qsoTable}.mode")
            ->get();

        $bands = [];
        $modes = [];
        $totalQsos = 0;

        foreach ($qsos as $qso) {
            $band  = strtoupper($qso->band ?? '');
            $mode  = strtoupper($qso->mode ?? '');
            $count = $qso->count;
            $totalQsos += $count;
            if ($band !== '') $bands[$band] = ($bands[$band] ?? 0) + $count;
            if ($mode !== '') $modes[$mode] = ($modes[$mode] ?? 0) + $count;
        }

        $bandsArr = collect($bands)->map(fn($c, $l) => ['label' => $l, 'count' => $c])->values();
        $modesArr = collect($modes)->map(fn($c, $l) => ['label' => $l, 'count' => $c])->values();

        return response()->json(['bands' => $bandsArr, 'modes' => $modesArr, 'totalQsos' => $totalQsos]);
    }

    public function operatorStats(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $qsoTable     = (new Qso())->getTable();
        $logTable     = (new QsoLog())->getTable();
        $profileTable = (new Profile())->getTable();
        $sessionTable = (new OperatorSession())->getTable();

        $eventId = ($request->filled('event_id') && in_array((int) $request->event_id, $allowedIds))
            ? $request->integer('event_id')
            : null;

        $stats = Qso::from($qsoTable)
            ->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
            ->join($profileTable, "{$logTable}.profile_id", '=', "{$profileTable}.id")
            ->whereIn("{$logTable}.event_id", $allowedIds)
            ->when($eventId, fn($q) => $q->where("{$logTable}.event_id", $eventId))
            ->selectRaw("{$profileTable}.callsign, {$profileTable}.user_id, count(*) as count")
            ->groupBy("{$profileTable}.callsign", "{$profileTable}.user_id")
            ->orderByDesc('count')
            ->get();

        $sessionHours = OperatorSession::whereNotNull('ended_at')
            ->whereIn('event_id', $allowedIds)
            ->when($eventId, fn($q) => $q->where('event_id', $eventId))
            ->selectRaw('user_id, SUM(TIMESTAMPDIFF(SECOND, started_at, ended_at)) as total_seconds')
            ->groupBy('user_id')
            ->pluck('total_seconds', 'user_id');

        $perSessionStats = OperatorSession::join($profileTable, "{$profileTable}.user_id", '=', "{$sessionTable}.user_id")
            ->join($logTable, "{$logTable}.profile_id", '=', "{$profileTable}.id")
            ->leftJoin($qsoTable, function ($join) use ($qsoTable, $logTable, $sessionTable) {
                $join->on("{$qsoTable}.log_id", '=', "{$logTable}.id")
                     ->whereColumn("{$qsoTable}.qso_date", '>=', "{$sessionTable}.started_at")
                     ->whereColumn("{$qsoTable}.qso_date", '<=', "{$sessionTable}.ended_at");
            })
            ->whereNotNull("{$sessionTable}.ended_at")
            ->whereIn("{$sessionTable}.event_id", $allowedIds)
            ->when($eventId, fn($q) => $q
                ->where("{$sessionTable}.event_id", $eventId)
                ->where("{$logTable}.event_id", $eventId)
            )
            ->selectRaw("
                {$sessionTable}.user_id,
                {$sessionTable}.id AS session_id,
                COUNT(DISTINCT {$qsoTable}.id) AS session_qso_count,
                TIMESTAMPDIFF(SECOND, MIN({$qsoTable}.qso_date), MAX({$qsoTable}.qso_date)) AS qso_span_seconds
            ")
            ->groupBy("{$sessionTable}.id", "{$sessionTable}.user_id")
            ->having('session_qso_count', '>', 0)
            ->having('qso_span_seconds', '>', 0)
            ->get();

        $sessionRates = $perSessionStats->groupBy('user_id')->map(
            fn($s) => $s->avg(fn($r) => $r->session_qso_count / ($r->qso_span_seconds / 3600))
        );

        $fileRates = QsoLog::join($qsoTable, "{$logTable}.id", '=', "{$qsoTable}.log_id")
            ->join($profileTable, "{$logTable}.profile_id", '=', "{$profileTable}.id")
            ->whereIn("{$logTable}.event_id", $allowedIds)
            ->when($eventId, fn($q) => $q->where("{$logTable}.event_id", $eventId))
            ->selectRaw("
                {$profileTable}.user_id,
                COUNT({$qsoTable}.id) AS qso_count,
                TIMESTAMPDIFF(SECOND, MIN({$qsoTable}.qso_date), MAX({$qsoTable}.qso_date)) AS span_seconds
            ")
            ->groupBy("{$logTable}.id", "{$profileTable}.user_id")
            ->having('span_seconds', '>', 0)
            ->get()
            ->groupBy('user_id')
            ->map(fn($f) => $f->avg(fn($r) => $r->qso_count / ($r->span_seconds / 3600)));

        $result = $stats->map(function ($row) use ($sessionHours, $sessionRates, $fileRates) {
            $seconds = (int) ($sessionHours[$row->user_id] ?? 0);
            $rate    = $sessionRates[$row->user_id] ?? $fileRates[$row->user_id] ?? null;
            return [
                'callsign'      => $row->callsign,
                'count'         => $row->count,
                'session_hours' => round($seconds / 3600, 1),
                'qso_per_hour'  => $rate !== null ? round($rate, 1) : null,
            ];
        });

        return response()->json($result);
    }

    public function activityStats(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $qsoTable = (new Qso())->getTable();
        $logTable = (new QsoLog())->getTable();

        $query = Qso::from($qsoTable)
            ->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
            ->whereIn("{$logTable}.event_id", $allowedIds);

        if ($request->filled('event_id') && in_array((int) $request->event_id, $allowedIds)) {
            $query->where("{$logTable}.event_id", $request->integer('event_id'));
        }

        $hourly = $query
            ->selectRaw("HOUR({$qsoTable}.qso_date) as hour, count(*) as count")
            ->groupByRaw("HOUR({$qsoTable}.qso_date)")
            ->orderBy('hour')
            ->get()
            ->keyBy('hour');

        $stats = [];
        for ($h = 0; $h < 24; $h++) {
            $stats[] = ['hour' => sprintf('%02d:00', $h), 'count' => (int) ($hourly[$h]->count ?? 0)];
        }

        return response()->json($stats);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $requested = array_filter(array_map('intval', explode(',', $request->query('event_ids', ''))));
        $ids       = empty($requested)
            ? $allowedIds
            : array_values(array_intersect($requested, $allowedIds));

        $sessions = OperatorSession::with('event:id,callsign')
            ->whereIn('event_id', $ids)
            ->orderByDesc('started_at')
            ->get()
            ->map(fn($s) => $this->formatSession($s));

        return response()->json($sessions);
    }

    public function logbook(Request $request): JsonResponse
    {
        return $request->query('view') === 'swl'
            ? $this->swlLogbook($request)
            : $this->qsoLogbook($request);
    }

    private function qsoLogbook(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $query = Qso::with(['log.profile', 'log.event:id,callsign,slug', 'swlEntries'])
            ->join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->whereIn('qso_logs.event_id', $allowedIds)
            ->orderByDesc('qso_date');

        if ($request->filled('event_id') && in_array((int) $request->event_id, $allowedIds)) {
            $query->where('qso_logs.event_id', $request->integer('event_id'));
        }
        if ($request->filled('user_id'))   $query->where('qso_logs.profile_id', $request->integer('user_id'));
        if ($request->filled('date_from')) $query->where('qso_date', '>=', $request->date_from);
        if ($request->filled('date_to'))   $query->where('qso_date', '<=', $request->date_to);
        if ($request->filled('band'))      $query->where('band', $request->band);
        if ($request->filled('mode'))      $query->where('mode', $request->mode);
        if ($request->filled('dxcc'))      $query->where('dxcc', $request->integer('dxcc'));
        if ($request->filled('call')) {
            $search = '%' . strtoupper($request->call) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('UPPER(qsos.call) LIKE ?', [$search])
                  ->orWhereExists(function ($sub) use ($search) {
                      $sub->selectRaw('1')
                          ->from('swl_entries')
                          ->whereColumn('swl_entries.qso_id', 'qsos.id')
                          ->whereRaw('UPPER(swl_entries.swl_call) LIKE ?', [$search]);
                  });
            });
        }

        $qsos = $query->select('qsos.*')->paginate(100);

        $qsos->through(fn($qso) => [
            'id'          => $qso->id,
            'call'        => $qso->call,
            'band'        => $qso->band,
            'mode'        => $qso->mode,
            'qso_date'    => $qso->qso_date,
            'profile_id'  => $qso->log->profile_id ?? null,
            'event'       => $qso->log->event ?? null,
            'user'        => $qso->log->profile ?? null,
            'swl_entries' => $qso->swlEntries->map(fn($s) => [
                'id'          => $s->id,
                'swl_call'    => $s->swl_call,
                'rst_rcvd'    => $s->rst_rcvd,
                'swl_name'    => $s->swl_name,
                'swl_qth'     => $s->swl_qth,
                'swl_country' => $s->swl_country,
            ]),
        ]);

        return response()->json($qsos);
    }

    private function swlLogbook(Request $request): JsonResponse
    {
        $user       = $request->user();
        $allowedIds = $this->allowedEventIds($user);

        $query = SwlEntry::with(['qso.log.profile', 'qso.log.event:id,callsign,slug'])
            ->join('qsos', 'swl_entries.qso_id', '=', 'qsos.id')
            ->join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->whereIn('qso_logs.event_id', $allowedIds)
            ->orderByDesc('qsos.qso_date');

        if ($request->filled('event_id') && in_array((int) $request->event_id, $allowedIds)) {
            $query->where('qso_logs.event_id', $request->integer('event_id'));
        }
        if ($request->filled('user_id'))   $query->where('qso_logs.profile_id', $request->integer('user_id'));
        if ($request->filled('date_from')) $query->where('qsos.qso_date', '>=', $request->date_from);
        if ($request->filled('date_to'))   $query->where('qsos.qso_date', '<=', $request->date_to);
        if ($request->filled('band'))      $query->where('qsos.band', $request->band);
        if ($request->filled('mode'))      $query->where('qsos.mode', $request->mode);
        if ($request->filled('dxcc'))      $query->where('qsos.dxcc', $request->integer('dxcc'));
        if ($request->filled('call')) {
            $search = '%' . strtoupper($request->call) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('UPPER(qsos.call) LIKE ?', [$search])
                  ->orWhereRaw('UPPER(swl_entries.swl_call) LIKE ?', [$search]);
            });
        }

        $entries = $query->select('swl_entries.*')->paginate(100);

        $entries->through(fn($swl) => [
            'id'          => $swl->id,
            'swl_call'    => $swl->swl_call,
            'rst_rcvd'    => $swl->rst_rcvd,
            'swl_name'    => $swl->swl_name,
            'swl_qth'     => $swl->swl_qth,
            'swl_country' => $swl->swl_country,
            'qso'         => [
                'id'         => $swl->qso->id,
                'call'       => $swl->qso->call,
                'band'       => $swl->qso->band,
                'mode'       => $swl->qso->mode,
                'qso_date'   => $swl->qso->qso_date,
                'profile_id' => $swl->qso->log->profile_id ?? null,
                'event'      => $swl->qso->log->event ?? null,
                'user'       => $swl->qso->log->profile ?? null,
            ],
        ]);

        return response()->json($entries);
    }

    public function dxccCountries(): JsonResponse
    {
        return response()->json(DxccHelper::allEntities());
    }

    private function allowedEvents(User $user)
    {
        if ($user->isAdmin()) {
            return Event::orderByDesc('start_date')->get(['id', 'callsign', 'slug', 'name', 'start_date', 'end_date']);
        }

        $ids = EventUploader::where('user_id', $user->id)->pluck('event_id');

        return Event::whereIn('id', $ids)
            ->orderByDesc('start_date')
            ->get(['id', 'callsign', 'slug', 'name', 'start_date', 'end_date']);
    }

    private function allowedEventIds(User $user): array
    {
        if ($user->isAdmin()) {
            return Event::pluck('id')->toArray();
        }

        return EventUploader::where('user_id', $user->id)->pluck('event_id')->toArray();
    }

    private function allowedUsers(User $user, array $eventIds)
    {
        if ($user->isAdmin()) {
            return User::with('profile')->orderBy('id')->get();
        }

        $profileIds = QsoLog::whereIn('event_id', $eventIds)->distinct()->pluck('profile_id');

        return User::with('profile')
            ->whereHas('profile', fn($q) => $q->whereIn('id', $profileIds))
            ->orderBy('id')
            ->get();
    }

    private function formatSession(OperatorSession $s): array
    {
        return [
            'id'             => $s->id,
            'event_id'       => $s->event_id,
            'event_callsign' => $s->relationLoaded('event') ? $s->event?->callsign : null,
            'callsign'       => $s->operator_callsign,
            'band'           => $s->band,
            'mode'           => $s->mode,
            'started_at'     => $s->started_at->utc()->toIso8601String(),
            'started_at_ms'  => $s->started_at->utc()->timestamp * 1000,
            'ended_at'       => $s->ended_at?->utc()->toIso8601String(),
            'ended_at_ms'    => $s->ended_at ? $s->ended_at->utc()->timestamp * 1000 : null,
            'duration_s'     => $s->durationSeconds(),
            'active'         => $s->isActive(),
        ];
    }
}

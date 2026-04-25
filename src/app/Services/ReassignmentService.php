<?php

namespace App\Services;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Models\RejectedQso;

class ReassignmentService
{
    /**
     * Analyse a collection/array of rejected QSOs and return per-QSO results.
     * Does NOT write to the database — callers decide what to persist.
     *
     * @param Event $event
     * @param iterable<RejectedQso> $rejectedQsos
     * @return array<array{id:int,reassigned_to:string|null,error:string|null}>
     */
    public function processRejectedQsos(Event $event, iterable $rejectedQsos): array
    {
        $results = [];
        foreach ($rejectedQsos as $rq) {
            $results[] = $this->processRejectedQso($event, $rq);
        }
        return $results;
    }

    private function processRejectedQso(Event $event, RejectedQso $rejectedQso): array
    {
        $result = [
            'id'            => $rejectedQso->id,
            'reassigned_to' => null,
            'error'         => null,
        ];

        try {
            if ($rejectedQso->reason === 'outside_session') {
                $result['reassigned_to'] = $this->handleOutsideSession($event, $rejectedQso);
            } elseif ($rejectedQso->reason === 'band_mode_conflict') {
                $result['reassigned_to'] = $this->handleBandModeConflict($event, $rejectedQso);
            }
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    private function handleOutsideSession(Event $event, RejectedQso $rejectedQso): ?string
    {
        $sessions = OperatorSession::where('event_id', $event->id)
            ->where('band', $rejectedQso->band)
            ->where('mode', $rejectedQso->mode)
            ->where('started_at', '<=', $rejectedQso->qso_date)
            ->where(function ($q) use ($rejectedQso) {
                $q->whereNull('ended_at')
                  ->orWhere('ended_at', '>=', $rejectedQso->qso_date);
            })
            ->with('user.profile:id,user_id,callsign')
            ->get();

        if ($sessions->isEmpty()) {
            return null;
        }

        // Pick the operator who logged the most QSOs in this band/mode during the matching session(s)
        $operatorCounts = [];
        foreach ($sessions as $session) {
            $ended = $session->ended_at ?? now();
            $operatorCounts[$session->user_id] = Qso::where('band', $rejectedQso->band)
                ->where('mode', $rejectedQso->mode)
                ->where('qso_date', '>=', $session->started_at)
                ->where('qso_date', '<=', $ended)
                ->whereHas('log', fn($q) => $q->where('event_id', $event->id))
                ->count();
        }

        $winnerId = array_key_first(
            array_filter($operatorCounts, fn($c) => $c === max($operatorCounts))
        );

        return $winnerId
            ? $sessions->firstWhere('user_id', $winnerId)?->user?->profile?->callsign
            : null;
    }

    private function handleBandModeConflict(Event $event, RejectedQso $rejectedQso): ?string
    {
        $session = OperatorSession::where('event_id', $event->id)
            ->where('band', $rejectedQso->band)
            ->where('mode', $rejectedQso->mode)
            ->where('started_at', '<=', $rejectedQso->qso_date)
            ->where(function ($q) use ($rejectedQso) {
                $q->whereNull('ended_at')
                  ->orWhere('ended_at', '>=', $rejectedQso->qso_date);
            })
            ->with('user.profile:id,user_id,callsign')
            ->first();

        return $session?->user?->profile?->callsign;
    }
}

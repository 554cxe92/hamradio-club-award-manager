<?php

namespace App\Services;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use Illuminate\Support\Facades\DB;

class ReassignmentService
{
    public function processRejectedQsos(Event $event, array $rejectedQsos): array
    {
        $results = [];
        foreach ($rejectedQsos as $rq) {
            $result = $this->processRejectedQso($event, $rq);
            $results[] = $result;
        }
        return $results;
    }

    private function processRejectedQso(Event $event, RejectedQso $rejectedQso): array
    {
        $result = [
            'id' => $rejectedQso->id,
            'reassigned_to' => null,
            'error' => null,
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
        // Find all operators with active sessions during this QSO time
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

        // Calculate QSO counts per operator in this time slot
        $operatorCounts = [];
        foreach ($sessions as $session) {
            $operatorCounts[$session->user_id] = 0;
        }

        // Count QSOs for each operator in the same time slot
        foreach ($sessions as $session) {
            $qsoCount = Qso::where('band', $rejectedQso->band)
                ->where('mode', $rejectedQso->mode)
                ->where('qso_date', '>=', $session->started_at)
                ->where('qso_date', '<=', $session->ended_at)
                ->whereHas('log', function ($q) use ($event) {
                    $q->where('event_id', $event->id);
                })
                ->count();

            $operatorCounts[$session->user_id] = $qsoCount;
        }

        // Find the operator with the most QSOs in this time slot
        $maxQsos = 0;
        $winner = null;
        foreach ($operatorCounts as $userId => $count) {
            if ($count > $maxQsos) {
                $maxQsos = $count;
                $winner = $userId;
            }
        }

        return $winner ? $sessions->firstWhere('user_id', $winner)->user->profile->callsign : null;
    }

    private function handleBandModeConflict(Event $event, RejectedQso $rejectedQso): ?string
    {
        // Find registered timeslot with conflict
        $session = OperatorSession::where('event_id', $event->id)
            ->where('band', $rejectedQso->band)
            ->where('mode', $rejectedQso->mode)
            ->where('started_at', '<=', $rejectedQso->qso_date)
            ->where(function ($q) use ($rejectedQso) {
                $q->whereNull('ended_at')
                  ->orWhere('ended_at', '>=', $rejectedQso->qso_date);
            })
            ->first();

        return $session ? $session->user->profile->callsign : null;
    }
}

        $stats = [
            'processed' => $rejectedQsos->count(),
            'assigned' => 0,
            'errors' => []
        ];

        // Group rejected QSOs by reason
        $groupedQsos = $rejectedQsos->groupBy('reason');

        // Process "outside_session" QSOs
        if ($groupedQsos->has('outside_session')) {
            $stats = array_merge($stats, $this->processOutsideSessionQsos($event, $groupedQsos['outside_session']));
        }

        // Process "band_mode_conflict" QSOs
        if ($groupedQsos->has('band_mode_conflict')) {
            $stats = array_merge($stats, $this->processBandModeConflictQsos($event, $groupedQsos['band_mode_conflict']));
        }

        return $stats;
    }

    /**
     * Process "outside_session" QSOs by calculating statistics on operators with most QSOs in same time/band/mode slots.
     *
     * @param Event $event The event
     * @param \Illuminate\Support\Collection $rejectedQsos The rejected QSOs with outside_session reason
     * @return array Statistics of the processing
     */
    private function processOutsideSessionQsos(Event $event, $rejectedQsos): array
    {
        $stats = [
            'assigned' => 0,
            'errors' => []
        ];

        // Get all operator sessions for this event
        $sessions = OperatorSession::where('event_id', $event->id)
            ->whereNotNull('ended_at')
            ->with('user')
            ->get();

        if ($sessions->isEmpty()) {
            return $stats;
        }

        // Group sessions by user_id
        $sessionsByUser = $sessions->groupBy('user_id');

        // Get all QSOs for this event
        $eventQsos = Qso::whereHas('log', fn($q) => $q->where('event_id', $event->id))
            ->with('log')
            ->get();

        // Calculate QSO counts per operator per time slot
        $operatorSlotCounts = [];

        foreach ($eventQsos as $qso) {
            $log = $qso->log;
            if (!$log) continue;

            $userId = $log->profile->user_id ?? null;
            if (!$userId) continue;

            // Calculate time slot (rounded to hour)
            $qsoDate = $qso->qso_date;
            $timeSlot = $qsoDate->format('Y-m-d H:00:00');

            $band = $qso->band;
            $mode = $qso->mode;

            if (!isset($operatorSlotCounts[$userId][$timeSlot][$band][$mode])) {
                $operatorSlotCounts[$userId][$timeSlot][$band][$mode] = 0;
            }

            $operatorSlotCounts[$userId][$timeSlot][$band][$mode]++;
        }

        // Process each rejected QSO
        foreach ($rejectedQsos as $rejectedQso) {
            try {
                $qsoDate = $rejectedQso->qso_date;
                $timeSlot = $qsoDate->format('Y-m-d H:00:00');
                $band = $rejectedQso->band;
                $mode = $rejectedQso->mode;

                // Find the operator with the most QSOs in the same time slot and band/mode
                $bestOperator = null;
                $maxCount = 0;

                foreach ($sessionsByUser as $userId => $userSessions) {
                    // Check if user has a session in this time slot
                    $inSession = false;
                    foreach ($userSessions as $session) {
                        if ($qsoDate >= $session->started_at && $qsoDate <= $session->ended_at) {
                            $inSession = true;
                            break;
                        }
                    }

                    if (!$inSession) {
                        continue;
                    }

                    // Calculate QSO count for this operator in the same time slot and band/mode
                    $count = $operatorSlotCounts[$userId][$timeSlot][$band][$mode] ?? 0;

                    if ($count > $maxCount) {
                        $maxCount = $count;
                        $bestOperator = $userId;
                    }
                }

                // Assign to the best operator if found
                if ($bestOperator !== null) {
                    $this->assignQso($rejectedQso, $bestOperator);
                    $stats['assigned']++;
                }
            } catch (\Exception $e) {
                $stats['errors'][] = "Error processing rejected QSO ID {$rejectedQso->id}: " . $e->getMessage();
            }
        }

        return $stats;
    }

    /**
     * Process "band_mode_conflict" QSOs by identifying registered timeslots with conflicts.
     *
     * @param Event $event The event
     * @param \Illuminate\Support\Collection $rejectedQsos The rejected QSOs with band_mode_conflict reason
     * @return array Statistics of the processing
     */
    private function processBandModeConflictQsos(Event $event, $rejectedQsos): array
    {
        $stats = [
            'assigned' => 0,
            'errors' => []
        ];

        // Get all operator sessions for this event
        $sessions = OperatorSession::where('event_id', $event->id)
            ->whereNotNull('ended_at')
            ->with('user')
            ->get();

        if ($sessions->isEmpty()) {
            return $stats;
        }

        // Group sessions by user_id
        $sessionsByUser = $sessions->groupBy('user_id');

        // Get all QSOs for this event
        $eventQsos = Qso::whereHas('log', fn($q) => $q->where('event_id', $event->id))
            ->with('log')
            ->get();

        // Calculate QSO counts per operator per time slot
        $operatorSlotCounts = [];

        foreach ($eventQsos as $qso) {
            $log = $qso->log;
            if (!$log) continue;

            $userId = $log->profile->user_id ?? null;
            if (!$userId) continue;

            // Calculate time slot (rounded to hour)
            $qsoDate = $qso->qso_date;
            $timeSlot = $qsoDate->format('Y-m-d H:00:00');

            $band = $qso->band;
            $mode = $qso->mode;

            if (!isset($operatorSlotCounts[$userId][$timeSlot][$band][$mode])) {
                $operatorSlotCounts[$userId][$timeSlot][$band][$mode] = 0;
            }

            $operatorSlotCounts[$userId][$timeSlot][$band][$mode]++;
        }

        // Process each rejected QSO
        foreach ($rejectedQsos as $rejectedQso) {
            try {
                $qsoDate = $rejectedQso->qso_date;
                $timeSlot = $qsoDate->format('Y-m-d H:00:00');
                $band = $rejectedQso->band;
                $mode = $rejectedQso->mode;

                // Find the operator with the most QSOs in the same time slot and band/mode
                $bestOperator = null;
                $maxCount = 0;

                foreach ($sessionsByUser as $userId => $userSessions) {
                    // Check if user has a session in this time slot
                    $inSession = false;
                    foreach ($userSessions as $session) {
                        if ($qsoDate >= $session->started_at && $qsoDate <= $session->ended_at) {
                            $inSession = true;
                            break;
                        }
                    }

                    if (!$inSession) {
                        continue;
                    }

                    // Calculate QSO count for this operator in the same time slot and band/mode
                    $count = $operatorSlotCounts[$userId][$timeSlot][$band][$mode] ?? 0;

                    if ($count > $maxCount) {
                        $maxCount = $count;
                        $bestOperator = $userId;
                    }
                }

                // Assign to the best operator if found
                if ($bestOperator !== null) {
                    $this->assignQso($rejectedQso, $bestOperator);
                    $stats['assigned']++;
                }
            } catch (\Exception $e) {
                $stats['errors'][] = "Error processing rejected QSO ID {$rejectedQso->id}: " . $e->getMessage();
            }
        }

        return $stats;
    }

    /**
     * Assign a rejected QSO to a specific operator.
     *
     * @param RejectedQso $rejectedQso The rejected QSO to assign
     * @param int $userId The user ID to assign to
     * @return void
     */
    private function assignQso(RejectedQso $rejectedQso, int $userId): void
    {
        // Get the user's profile
        $profile = Profile::where('user_id', $userId)->first();
        if (!$profile) {
            return;
        }

        // Get the log for this rejected QSO
        $log = QsoLog::where('profile_id', $profile->id)
            ->where('event_id', $rejectedQso->event_id)
            ->first();

        // If no log exists for this user, create one
        if (!$log) {
            $log = QsoLog::create([
                'profile_id' => $profile->id,
                'event_id' => $rejectedQso->event_id,
                'filename' => 'reassigned-' . $rejectedQso->id . '.adi',
                'storage_path' => 'reassigned-' . $rejectedQso->id . '.adi',
                'uploaded_at' => now(),
            ]);
        }

        // Create a new QSO record
        $qso = new Qso([
            'log_id' => $log->id,
            'call' => $rejectedQso->call,
            'band' => $rejectedQso->band,
            'mode' => $rejectedQso->mode,
            'submode' => $rejectedQso->submode,
            'freq' => $rejectedQso->freq,
            'qso_date' => $rejectedQso->qso_date,
            'rst_sent' => $rejectedQso->rst_sent,
            'rst_rcvd' => $rejectedQso->rst_rcvd,
            'dxcc' => null,
            'country' => null,
            'name' => null,
            'qth' => null,
            'cont' => null,
            'cqz' => null,
            'ituz' => null,
            'gridsquare' => null,
            'lat' => null,
            'lon' => null,
            'state' => null,
            'qsl_sent' => null,
            'qsl_rcvd' => null,
            'tx_pwr' => null,
            'comment' => null,
            'time_off' => null,
            'my_gridsquare' => null,
            'my_name' => null,
            'my_city' => null,
            'my_dxcc' => null,
            'my_country' => null,
            'my_cqz' => null,
            'my_ituz' => null,
        ]);

        $qso->save();

        // Update the rejected QSO with assignment info
        $rejectedQso->update([
            'reassigned_to_user_id' => $userId,
            'reassignment_timestamp' => now(),
        ]);
    }
}
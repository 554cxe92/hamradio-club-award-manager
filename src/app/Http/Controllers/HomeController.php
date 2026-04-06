<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventUploader;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $user       = Auth::user();
        $isOperator = $user && !$user->isAdmin();

        $query = Event::query()
            ->withCount('logs')
            ->withCount(['operatorSessions as active_sessions_count' => function ($query) {
                $query->whereNull('ended_at');
            }]);

        // Operators only see running events they are authorized to operate
        if ($isOperator) {
            $authorizedIds = EventUploader::where('user_id', $user->id)->pluck('event_id');
            $query->whereIn('id', $authorizedIds);
        }

        $events = $query->orderByDesc('start_date')
            ->get()
            ->map(function (Event $event) {
                $now     = now();
                $started = $event->start_date->lte($now);
                $ended   = $event->end_date->lt($now);
                $status  = $started && !$ended ? 'running' : ($ended ? 'ended' : 'planned');

                return [
                    'id'        => $event->id,
                    'slug'      => $event->slug,
                    'callsign'  => $event->callsign,
                    'name'      => $event->name,
                    'startDate' => $event->start_date,
                    'endDate'   => $event->end_date,
                    'logsCount' => $event->logs_count,
                    'days'      => (int) ceil($event->start_date->diffInDays($event->end_date)),
                    'status'    => $status,
                    'isOnAir'   => $event->active_sessions_count > 0,
                ];
            });

        // Hide planned events for everyone (managed via admin panel only)
        $events = $events->whereIn('status', ['running', 'ended'])->values();

        // Operators: only running events they can operate on
        if ($isOperator) {
            $events = $events->where('status', 'running')->values();
        }

        return view('home', compact('events'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $events = Event::orderByDesc('start_date')->get();
        $users  = User::with('profile')->orderBy('id')->get();
        $isProd = config('app.mode') === 'PROD';

        return view('admin.index', compact('events', 'users', 'isProd'));
    }
}

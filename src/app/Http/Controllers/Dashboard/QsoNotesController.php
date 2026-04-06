<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Qso;
use Illuminate\Http\Request;

class QsoNotesController extends Controller
{
    public function update(Request $request, $qsoId)
    {
        $request->validate([
            'comment' => 'nullable|string|max:500',
        ]);

        $qso = Qso::findOrFail($qsoId);

        // Check ownership
        $user = $request->user();
        $profile = $user->profile;
        
        if ($qso->log->profile_id !== $profile->id && !$user->isAdmin()) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        $qso->comment = $request->input('comment');
        $qso->save();

        return response()->json(['success' => true, 'comment' => $qso->comment]);
    }
}

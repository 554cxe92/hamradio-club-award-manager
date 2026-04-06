<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Services\DxccLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DxccEnrichController extends Controller
{
    public function __construct(private DxccLookupService $dxcc) {}

    public function show(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request);

        if (! $profile) {
            return response()->json(['missing' => 0]);
        }

        return response()->json(['missing' => $this->dxcc->missingCount($profile->id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request);

        if (! $profile) {
            return response()->json(['enriched' => 0, 'remaining' => 0]);
        }

        return response()->json($this->dxcc->enrichProfile($profile->id, 50));
    }

    private function resolveProfile(Request $request): ?Profile
    {
        $user = $request->user();

        if ($user->isAdmin() && $request->filled('profile_id')) {
            return Profile::find($request->integer('profile_id'));
        }

        return $user->profile;
    }
}

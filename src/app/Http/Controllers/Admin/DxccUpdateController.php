<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

class DxccUpdateController extends Controller
{
    public function store(): JsonResponse
    {
        $exitCode = Artisan::call('dxcc:update');
        $output   = trim(Artisan::output());

        if ($exitCode !== 0) {
            return response()->json(['ok' => false, 'message' => $output ?: 'DXCC update failed.'], 500);
        }

        return response()->json(['ok' => true, 'message' => $output ?: 'DXCC prefix table rebuilt successfully.']);
    }
}

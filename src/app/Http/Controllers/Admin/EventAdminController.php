<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AwardRecord;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EventAdminController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $isProd = config('app.mode') === 'PROD';

        $data = $request->validate([
            'slug'       => ['required', 'string', 'max:120', 'unique:events,slug', 'regex:/^[a-z0-9-]+$/'],
            'callsign'   => ['required', 'string', 'max:20'],
            'name'       => ['nullable', 'string', 'max:255'],
            'story'      => ['nullable', 'string'],
            'start_date' => ['required', 'date', ...($isProd ? ['after_or_equal:now'] : [])],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date', ...($isProd ? ['after:now'] : [])],
        ]);

        $event = Event::create([
            'slug'       => $data['slug'],
            'callsign'   => strtoupper($data['callsign']),
            'name'       => $data['name'] ?? '',
            'story'      => $data['story'] ?? '',
            'start_date' => $data['start_date'],
            'end_date'   => $data['end_date'],
        ]);

        return response()->json($event, 201);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        $hasStarted = $event->start_date->lte(now());

        if (config('app.mode') === 'PROD' && $hasStarted) {
            $locked = array_intersect(
                array_keys($request->all()),
                ['start_date', 'end_date', 'diploma_conditions', 'allowed_bands_modes']
            );
            if (!empty($locked)) {
                return response()->json([
                    'message' => 'These fields are locked in PROD mode once an event has started: ' . implode(', ', $locked),
                ], 422);
            }
        }

        $data = $request->validate([
            'slug'       => ['sometimes', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/',
                             Rule::unique('events', 'slug')->ignore($event->id)],
            'callsign'   => ['sometimes', 'string', 'max:20'],
            'name'       => ['sometimes', 'nullable', 'string', 'max:255'],
            'story'      => ['sometimes', 'nullable', 'string'],
            'start_date' => ['sometimes', 'date'],
            'end_date'   => ['sometimes', 'date'],
            // Diploma / PDF fields
            'diploma_conditions'  => ['sometimes', 'nullable', 'array'],
            'diploma_pdf_mapping' => ['sometimes', 'nullable', 'array'],
            'diploma_font'        => ['sometimes', 'nullable', 'string'],
            'diploma_font_size'   => ['sometimes', 'nullable', 'numeric'],
            'diploma_font_spacing'=> ['sometimes', 'nullable', 'numeric'],
            'diploma_font_color'  => ['sometimes', 'nullable', 'string', 'max:7'],
            'diploma_offset_x'    => ['sometimes', 'nullable', 'numeric'],
            'diploma_offset_y'    => ['sometimes', 'nullable', 'numeric'],
            'allowed_bands_modes' => ['sometimes', 'nullable', 'array'],
            // LoTW
            'lotw_callsign'      => ['sometimes', 'nullable', 'string'],
            'lotw_username'      => ['sometimes', 'nullable', 'string'],
            'lotw_password'      => ['sometimes', 'nullable', 'string'],
            'lotw_cert_password' => ['sometimes', 'nullable', 'string'],
            // QRZ
            'qrz_api_key'         => ['sometimes', 'nullable', 'string'],
            // Home DXCC
            'home_dxcc'           => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9999'],
            'home_continent'      => ['sometimes', 'nullable', 'string', 'max:2'],
        ]);

        if (isset($data['callsign'])) {
            $data['callsign'] = strtoupper($data['callsign']);
        }

        $event->update($data);

        return response()->json($event->fresh());
    }

    public function show(Event $event): JsonResponse
    {
        return response()->json($event);
    }

     public function destroy(Event $event): JsonResponse
     {
         $event->delete();
        return response()->json(['ok' => true]);
     }

     /**
      * Look up DXCC data for a callsign (used to auto-fill home_dxcc / home_continent).
      */
    public function lookupDxcc(Request $request): JsonResponse
     {
         $callsign = strtoupper(trim($request->query('callsign', '')));
        if (strlen($callsign) < 1) {
            return response()->json(['error' => 'Callsign required.'], 400);
         }

         $lookup = app(\App\Services\DxccLookupService::class)->lookup($callsign);
        if (!$lookup) {
            return response()->json(['error' => 'DXCC not found.'], 404);
         }

        return response()->json([
             'dxcc'     => $lookup['dxcc'],
             'country'  => $lookup['country'] ?? '',
             'cont'     => $lookup['cont'] ?? '',
             'cqz'      => $lookup['cqz'] ?? null,
             'ituz'     => $lookup['ituz'] ?? null,
         ]);
     }
}

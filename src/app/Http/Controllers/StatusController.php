<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Response;

class StatusController extends Controller
{
    /**
     * Returns a dynamic SVG image indicating if the event is "On Air".
     * Usage: <img src="https://your-domain.com/event/hb9vc-2026/status-image" />
     */
    public function onAirImage(string $slug): Response
    {
        $event = Event::where('slug', $slug)->firstOrFail();
        
        $activeSession = $event->operatorSessions()->whereNull('ended_at')->first();
        
        if ($activeSession) {
             // Format the detailed text with event callsign, operator callsign, band, and mode
             $text1 = "{$event->callsign} ON AIR \u{00B7} {$activeSession->band} \u{00B7} {$activeSession->mode}";
             $text2 = "Operator: {$activeSession->operator_callsign}";
             $isOnAir = true;
             $cy = 45; // Center LED with first line when two lines
             $text1Y = 45;
             $text2Y = 75;
         } else {
             $text1 = 'OFF AIR';
             $text2 = '';
             $isOnAir = false;
             $cy = 60; // Center LED vertically in single-line layout
             $text1Y = 60;
             $text2Y = 75;
         }
        
         $color = $isOnAir ? '#ef4444' : '#22c55e'; // Red vs Green
         $width = 400;
         $height = 120;

         $svg = <<<SVG
<svg width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}" xmlns="http://www.w3.org/2000/svg">
     <rect width="{$width}" height="{$height}" rx="12" fill="#374151"/>
     <circle cx="25" cy="{$cy}" r="12" fill="{$color}">
         {$this->getPulsateAnimation($isOnAir)}
     </circle>
     <text x="50" y="{$text1Y}" font-family="Arial, sans-serif" font-size="20" font-weight="bold" fill="white" dominant-baseline="middle">{$text1}</text>
     <text x="50" y="{$text2Y}" font-family="Arial, sans-serif" font-size="20" font-weight="bold" fill="white" dominant-baseline="middle">{$text2}</text>
</svg>
SVG;

        return response($svg)
            ->header('Content-Type', 'image/svg+xml')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function getPulsateAnimation(bool $isOnAir): string
    {
        if (!$isOnAir) return '';
        
        return '<animate attributeName="opacity" values="1;0.4;1" dur="1.5s" repeatCount="indefinite" />';
    }
}

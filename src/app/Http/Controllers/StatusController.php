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
        
        $isOnAir = $event->operatorSessions()->whereNull('ended_at')->exists();
        
        $color = $isOnAir ? '#ef4444' : '#22c55e'; // Red vs Green
        $text  = $isOnAir ? 'ON AIR' : 'OFF AIR';
        $width = 80;
        $height = 20;

        $svg = <<<SVG
<svg width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}" xmlns="http://www.w3.org/2000/svg">
    <rect width="{$width}" height="{$height}" rx="4" fill="#374151"/>
    <circle cx="10" cy="10" r="5" fill="{$color}">
        {$this->getPulsateAnimation($isOnAir)}
    </circle>
    <text x="22" y="14" font-family="Arial, sans-serif" font-size="10" font-weight="bold" fill="white">{$text}</text>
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

<?php

/**
 * HAM Radio Club Award Manager
 * Copyright (C) 2026 Christian Ioiart (HB9HWY)
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. See the LICENSE file in the project root for details.
 */

namespace App\Services;

use App\Models\AwardRecord;
use App\Models\Event;
use App\Models\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use mikehaertl\pdftk\Pdf as Pdftk;
use setasign\Fpdi\Fpdi;

/**
 * Generates diploma PDFs by overlaying text onto a PDF template.
 *
 * Template format: the blank diploma is stored at Event.diploma_pdf_path
 * (inside the 'uploads' disk). It must be PDF 1.4 or lower (uncompressed
 * page streams) for FPDI free to parse it. Export as PDF 1.4 from Inkscape
 * or LibreOffice Draw.
 *
 * Field mapping (Event.diploma_pdf_mapping) is an array of objects:
 *   [
 *     {"field": "callsign",       "x": 105, "y": 148, "align": "C"},
 *     {"field": "award_no",       "x": 50,  "y": 165, "prefix": "#", "align": "L"},
 *     {"field": "mode",           "x": 160, "y": 165, "align": "R"},
 *     {"field": "date",           "x": 105, "y": 180, "format": "d.m.Y", "align": "C"},
 *     {"field": "event_callsign", "x": 105, "y": 100, "align": "C"},
 *     {"field": "event_name",     "x": 105, "y": 90,  "align": "C", "size": 10},
 *     {"field": "text",           "x": 20,  "y": 220, "content": "Static text"}
 *   ]
 *
 * Coordinates are in mm from top-left. Supported align: L, C, R.
 */
class DiplomaGeneratorService
{
    public function __construct(
        private DiplomaService    $diploma,
        private DxccLookupService $dxccLookup,
    ) {}

    /**
     * Generate (or return cached) diploma PDF for the given callsign + event.
     *
     * When $targetMode is supplied (CW / Phone / Digital / Mixed), only QSOs
     * belonging to that mode category are used for the eligibility check and the
     * resulting AwardRecord is scoped to that mode, allowing multiple diplomas per
     * callsign per event.  When null, the mode is derived automatically from the
     * full QSO set (legacy / single-diploma behaviour).
     *
     * @param  array<array{band:string|null,mode:string|null}> $qsos  All QSO rows for this callsign
     * @param  Profile|object $profile  Model or object with ->callsign
     * @param  string|null    $targetMode  CW | Phone | Digital | Mixed | null
     * @param  string         $awardType   'qso' (default) or 'swl'
     * @return string  Storage path of the generated PDF (relative to uploads disk)
     * @throws \RuntimeException  When the operator is not eligible for the requested mode
     */
    public function generate(Event $event, $profile, array $qsos, ?string $targetMode = null, string $awardType = 'qso'): string
    {
        $conditions    = $event->diploma_conditions ?? [];
        $eventDxccInfo = $this->resolveEventDxccInfo($event);

        // Derive the effective mode and the QSO subset to check eligibility against.
        $effectiveMode = $targetMode ?? $this->diploma->computeAwardMode($qsos);
        $filteredQsos  = $this->diploma->filterQsosByMode($qsos, $effectiveMode);

        $result = $this->diploma->checkEligibility($filteredQsos, $conditions, $eventDxccInfo);

        if (! $result['eligible']) {
            throw new \RuntimeException('Not eligible for ' . $effectiveMode . ': ' . $result['progress']);
        }

        $targetCallsign = strtoupper($profile->callsign);

        return DB::transaction(function () use ($event, $targetCallsign, $effectiveMode, $awardType) {
            /** @var AwardRecord|null $award */
            $award = AwardRecord::where('event_id', $event->id)
                ->where('callsign', $targetCallsign)
                ->where('mode', $effectiveMode)
                ->where('award_type', $awardType)
                ->lockForUpdate()
                ->first();

            // Return cached PDF when it still exists on disk.
            if ($award?->pdf_path && Storage::disk('uploads')->exists($award->pdf_path)) {
                return $award->pdf_path;
            }

            if (! $award) {
                $awardNo = AwardRecord::nextAwardNo($event->id);
                $award   = AwardRecord::create([
                    'event_id'   => $event->id,
                    'callsign'   => $targetCallsign,
                    'award_no'   => $awardNo,
                    'mode'       => $effectiveMode,
                    'award_type' => $awardType,
                    'issued_at'  => now(),
                ]);
            }

            $pdfPath = $this->renderPdf($event, $award);
            $award->update(['pdf_path' => $pdfPath]);

            return $pdfPath;
        });
    }

    // ─── Internal ───────────────────────────────────────────────────────────────

    private function resolveEventDxccInfo(Event $event): array
    {
        if ($event->home_dxcc && $event->home_continent) {
            return ['dxcc' => $event->home_dxcc, 'cont' => $event->home_continent];
        }
        $lookup = $this->dxccLookup->lookup($event->callsign);
        return $lookup ? ['dxcc' => $lookup['dxcc'], 'cont' => $lookup['cont']] : [];
    }

    public function renderPdf(Event $event, AwardRecord $award): string
    {
        $mapping = $event->diploma_pdf_mapping ?? [];
        if (! is_array($mapping) || array_is_list($mapping) === false) {
            $mapping = [];
        }

        Storage::disk('uploads')->makeDirectory('diplomas');
        $safeCallsign = str_replace('/', '-', $award->callsign);
        $filename = 'diplomas/' . $event->slug . '_' . $safeCallsign . '_' . $award->award_no . '.pdf';
        $outPath  = Storage::disk('uploads')->path($filename);

        // ── New format: mapping has pdf_field keys ────────────────────────────────
        // If x/y coordinates are present, fall through to FPDI overlay below.
        // If no coordinates (legacy pdftk path), fill AcroForm via pdftk.
        if (! empty($mapping) && isset($mapping[0]['pdf_field'])) {
            $hasCoords = isset($mapping[0]['x']);
            if (! $hasCoords) {
                return $this->renderPdfByFields($event, $award, $mapping, $outPath, $filename);
            }
            // Has coordinates — fall through to FPDI loop (renders transparently)
        }

        // ── Legacy format: x/y coordinate overlay via FPDI ───────────────────────

        // Fallback default layout when no mapping is configured
        if (empty($mapping)) {
            $mapping = [
                ['field' => 'event_name',     'x' => 148.5, 'y' => 60,  'align' => 'C', 'size' => 20],
                ['field' => 'text',           'x' => 148.5, 'y' => 85,  'align' => 'C', 'size' => 13, 'content' => 'Award Diploma'],
                ['field' => 'callsign',       'x' => 148.5, 'y' => 115, 'align' => 'C', 'size' => 28],
                ['field' => 'award_no',       'x' => 148.5, 'y' => 145, 'align' => 'C', 'size' => 13],
                ['field' => 'mode',           'x' => 148.5, 'y' => 158, 'align' => 'C', 'size' => 13],
                ['field' => 'date',           'x' => 148.5, 'y' => 171, 'align' => 'C', 'size' => 11, 'format' => 'd.m.Y'],
                ['field' => 'event_callsign', 'x' => 148.5, 'y' => 190, 'align' => 'C', 'size' => 11],
            ];
        }

        // Event-level typography defaults (per-field overrides may shadow these)
        // diploma_font_spacing is stored in pt; convert to mm for FPDF rendering
        $ptToMm         = 25.4 / 72.0;
        $defaultFont    = (string) ($event->diploma_font ?? 'helvetica');
        $defaultSize    = max(6.0, (float) ($event->diploma_font_size ?? 14));
        $defaultSpacing = max(0.0, (float) ($event->diploma_font_spacing ?? 0)) * $ptToMm;
        $defaultColor   = $this->hexToRgb((string) ($event->diploma_font_color ?? '#000000'));
        $offsetX        = (float) ($event->diploma_offset_x ?? 0);
        $offsetY        = (float) ($event->diploma_offset_y ?? 0);

        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        $templateFile     = null;
        $templateImported = false;

        if ($event->diploma_pdf_path && Storage::disk('uploads')->exists($event->diploma_pdf_path)) {
            $templateFile = Storage::disk('uploads')->path($event->diploma_pdf_path);
        }

        if ($templateFile) {
            try {
                $pdf->setSourceFile($templateFile);
                $tplId  = $pdf->importPage(1);
                $tplSz  = $pdf->getTemplateSize($tplId);
                $orient = ($tplSz['width'] > $tplSz['height']) ? 'L' : 'P';
                $pdf->AddPage($orient, [$tplSz['width'], $tplSz['height']]);
                $pdf->useTemplate($tplId, 0, 0, $tplSz['width'], $tplSz['height']);
                $templateImported = true;
            } catch (\Throwable) {
                $pdf = new Fpdi();
                $pdf->SetAutoPageBreak(false);
                $pdf->SetMargins(0, 0, 0);
            }
        }

        if (! $templateImported) {
            $pdf->AddPage('L', 'A4');
        }

        foreach ($mapping as $def) {
            if (! is_array($def)) continue;

            $x      = (float) ($def['x'] ?? 0) + $offsetX;
            $y      = (float) ($def['y'] ?? 0) + $offsetY;
            $w      = (float) ($def['w'] ?? 0);
            $h      = (float) ($def['h'] ?? 0);
            $prefix = (string) ($def['prefix'] ?? '');
            $suffix = (string) ($def['suffix'] ?? '');

            // Per-field typography — font is resolved lazily in applyFont(); store raw name here
            // spacing stored in pt → convert to mm
            $fieldFont    = (string) ($def['font'] ?? '');
            $fieldSize    = isset($def['size']) && $def['size'] !== ''
                ? max(6.0, (float) $def['size'])
                : $defaultSize;
            $fieldSpacing = isset($def['spacing']) && $def['spacing'] !== ''
                ? max(0.0, (float) $def['spacing']) * $ptToMm
                : $defaultSpacing;
            $fieldColor   = !empty($def['color'])
                ? $this->hexToRgb((string) $def['color'])
                : $defaultColor;

            // Determine the system value key: new AcroForm format uses 'system_value', legacy uses 'field'
            $systemKey = array_key_exists('system_value', $def) ? 'system_value' : 'field';

            $value = match ($def[$systemKey] ?? '') {
                'callsign'       => $award->callsign,
                'award_no'       => sprintf('%04d', $award->award_no),
                'mode'           => ($award->award_type === 'swl' ? 'SWL ' : '') . ($award->mode ?? ''),
                'award_type'     => $award->award_type === 'swl' ? 'SWL' : '',
                'date'           => $award->issued_at?->format((string) ($def['format'] ?? 'd.m.Y')) ?? '',
                'event_callsign' => $event->callsign,
                'event_name'     => $event->name,
                'text'           => (string) ($def['content'] ?? ''),
                default          => '',
            };

            $text = trim($prefix . $value . $suffix);
            if ($text === '') continue;

            // Determine horizontal alignment
            $align = strtoupper((string) ($def['align'] ?? 'L'));

            // Vertically center text within the field box when h > 0.
            // FPDF Cell places baseline near the bottom of the cell, so we size the
            // cell to the font height and offset it so it sits in the middle of the field.
            $fontSizeMm = $fieldSize * (25.4 / 72.0);
            $renderY    = $h > 0 ? $y + max(0.0, ($h - $fontSizeMm) / 2.0) : $y;
            $cellH      = $h > 0 ? $fontSizeMm : 0;

            $this->applyFont($pdf, $def['font'] ?? '', $fieldSize, $defaultFont);
            $pdf->SetTextColor(...$fieldColor);

            // Auto-fit: shrink font if text exceeds field box width ($w > 0).
            $fitWidth = $w > 0 ? $w : 0;
            if ($fitWidth > 0) {
                $fieldSize = $this->autoFitFont($pdf, $text, $fitWidth, $fieldSize, $def['font'] ?? '', $defaultFont);
                $fontSizeMm = $fieldSize * (25.4 / 72.0);
                $renderY    = $h > 0 ? $y + max(0.0, ($h - $fontSizeMm) / 2.0) : $y;
                $cellH      = $h > 0 ? $fontSizeMm : 0;
            }

            // Always use explicit positioning — FPDF Cell() does NOT constrain text width,
            // so even shrunken text can overflow the field box. writeText() handles alignment
            // and positioning correctly regardless of whether text exceeds the field.
            if ($fitWidth > 0) {
                // Constrained rendering: position based on field box edges.
                $renderX = match ($align) {
                    'C'     => $x + $fitWidth / 2,
                    'R'     => $x + $fitWidth,
                    default => $x,
                };
                $this->writeText($pdf, $renderX, $renderY, $text, $align, 0);
            } else {
                // Point-based, or field box with character spacing.
                $renderX = $w > 0
                    ? match ($align) {
                        'C'     => $x + $w / 2,
                        'R'     => $x + $w,
                        default => $x,
                    }
                    : $x;
                $this->writeText($pdf, $renderX, $renderY, $text, $align, $fieldSpacing);
            }
        }

        $pdf->Output($outPath, 'F');

        return $filename;
    }

    /**
     * Fill AcroForm fields in the PDF template using pdftk.
     * Used when diploma_pdf_mapping contains entries with 'pdf_field' keys.
     */
    private function renderPdfByFields(Event $event, AwardRecord $award, array $mapping, string $outPath, string $filename): string
    {
        $templateFile = Storage::disk('uploads')->path($event->diploma_pdf_path);

        $values = [];
        foreach ($mapping as $entry) {
            if (empty($entry['pdf_field']) || empty($entry['system_value'])) continue;

            $values[$entry['pdf_field']] = match ($entry['system_value']) {
                'callsign'       => $award->callsign,
                'award_no'       => 'No. ' . sprintf('%04d', $award->award_no),
                'mode'           => ($award->award_type === 'swl' ? 'SWL ' : '') . ($award->mode ?? ''),
                'award_type'     => $award->award_type === 'swl' ? 'SWL' : '',
                'date'           => $award->issued_at?->format((string) ($entry['format'] ?? 'd.m.Y')) ?? '',
                'event_callsign' => $event->callsign,
                'event_name'     => $event->name,
                'text'           => (string) ($entry['content'] ?? ''),
                default          => '',
            };
        }

        $pdf    = new Pdftk($templateFile);
        $result = $pdf->fillForm($values)->flatten()->saveAs($outPath);

        if ($result === false) {
            throw new \RuntimeException('pdftk error: ' . $pdf->getError());
        }

        return $filename;
    }

    /**
     * Write text with optional character spacing.
     * FPDF does not support native character spacing, so we write char-by-char.
     */
    private function writeText(Fpdi $pdf, float $x, float $y, string $text, string $align, float $spacing): void
    {
        if ($spacing <= 0) {
            $pdf->SetXY($x, $y);
            $pdf->Cell(0, 0, $text, 0, 0, $align, false);
            return;
        }

        $chars      = mb_str_split($text);
        $totalWidth = 0.0;
        foreach ($chars as $ch) {
            $totalWidth += $pdf->GetStringWidth($ch);
        }
        $totalWidth += $spacing * (count($chars) - 1);

        $curX = match ($align) {
            'C'     => $x - $totalWidth / 2,
            'R'     => $x - $totalWidth,
            default => $x,
        };

        foreach ($chars as $ch) {
            $pdf->SetXY($curX, $y);
            $pdf->Cell(0, 0, $ch, 0, 0, 'L', false);
            $curX += $pdf->GetStringWidth($ch) + $spacing;
        }
    }

    /**
     * Shrink font size until $text fits within $maxWidthMm.
     *
     * Steps down from $startSize in 0.25pt increments until GetStringWidth($text) <= $maxWidthMm,
     * or until the font reaches the minimum size ($minSize, default 3pt).
     *
     * @param Fpdi $pdf        The PDF writer instance.
     * @param string $text     The text to measure.
     * @param float $maxWidthMm Maximum width in mm the text must fit within.
     * @param float $startSize  Starting font size in pt.
     * @param string $fontName  Field-specific font name (may be empty → use default).
     * @param string $default   Event-level default font name (passed to applyFont).
     * @param float $minSize    Minimum allowed font size in pt.
     * @return float           The final font size in pt after auto-fitting.
     */
    private function autoFitFont(Fpdi $pdf, string $text, float $maxWidthMm, float $startSize, string $fontName, string $default, float $minSize = 3.0): float
    {
        $size = $startSize;
        $step = 0.25;

        while ($size >= $minSize) {
            $this->applyFont($pdf, $fontName, $size, $default);
            $width = $pdf->GetStringWidth($text);
            if ($width <= $maxWidthMm) {
                return $size;
            }
            $size -= $step;
        }

        // Return final size even if it doesn't fit
        $this->applyFont($pdf, $fontName, $size, $default);
        return $size;
    }

    /**
     * Set the active font on $pdf, loading a custom TTF font if available.
     *
     * @param string $fontName  Raw font name from the mapping (may be empty → use $default).
     * @param string $default   Event-level default raw font name.
     */
    private function applyFont(Fpdi $pdf, string $fontName, float $size, string $default): void
    {
        $raw = ($fontName !== '') ? $fontName : $default;

        $fontsDir  = Storage::disk('uploads')->path('fonts/');
        $slug      = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $raw));
        $phpFile   = $fontsDir . $slug . '.php';

        if ($slug !== '' && file_exists($phpFile)) {
            // Custom uploaded font — AddFont() is idempotent (skips if already registered)
            $pdf->AddFont($slug, '', $slug . '.php', $fontsDir);
            $pdf->SetFont($slug, '', $size);
        } else {
            $pdf->SetFont($this->mapFont($raw), '', $size);
        }
    }

    private function mapFont(string $font): string
    {
        return match (strtolower(trim($font))) {
            'courier', 'courier new', 'monospace' => 'Courier',
            'times', 'times new roman', 'serif'   => 'Times',
            default                                => 'Helvetica',
        };
    }

    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}

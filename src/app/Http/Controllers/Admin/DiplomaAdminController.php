<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AwardRecord;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use mikehaertl\pdftk\Pdf;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\PdfReader\PdfReader;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiplomaAdminController extends Controller
{
    /**
     * Upload a blank diploma PDF template for an event.
     * POST /admin/events/{event}/diploma-template
     */
    public function uploadTemplate(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'template' => ['required', 'file', 'mimes:pdf', 'max:10240'], // 10 MB
        ]);

        // Remove old template
        if ($event->diploma_pdf_path && Storage::disk('uploads')->exists($event->diploma_pdf_path)) {
            Storage::disk('uploads')->delete($event->diploma_pdf_path);
        }

        Storage::disk('uploads')->makeDirectory('templates');
        $path = $request->file('template')->storeAs(
            'templates',
            'event_' . $event->id . '_diploma.pdf',
            'uploads'
        );

        $event->update(['diploma_pdf_path' => $path]);

        return response()->json([
            'path'   => $path,
            'fields' => $this->readFields(Storage::disk('uploads')->path($path)),
        ]);
    }

    /**
     * Return the AcroForm field names from the uploaded template.
     * GET /admin/events/{event}/diploma-fields
     */
    public function getFields(Event $event): JsonResponse
    {
        if (! $event->diploma_pdf_path || ! Storage::disk('uploads')->exists($event->diploma_pdf_path)) {
            return response()->json(['fields' => []]);
        }

        $fields = $this->readFields(Storage::disk('uploads')->path($event->diploma_pdf_path));

        return response()->json([
            'fields'  => $fields,
            'mapping' => $event->diploma_pdf_mapping ?? [],
        ]);
    }

    /**
     * Read AcroForm field names and positions from a PDF using FPDI's PdfReader.
     *
     * Uses Page::getBoundary(CROP_BOX) and Page::getRotation() to correctly map
     * widget /Rect coordinates (PDF points, bottom-left origin) to FPDI/FPDF mm
     * coordinates (top-left origin), accounting for page rotation.
     *
     * Falls back to pdftk getDataFields (no position data) if FPDI parsing fails.
     *
     * @return array<array{name: string, x: float, y: float, w: float, h: float}>
     */
    private function readFields(string $filePath): array
    {
        try {
            $reader    = StreamReader::createByFile($filePath);
            $parser    = new PdfParser($reader);
            $pdfReader = new PdfReader($parser);

            $page     = $pdfReader->getPage(1);
            $bbox     = $page->getBoundary(PageBoundaries::CROP_BOX); // falls back to MediaBox
            $rotation = $page->getRotation();

            if ($bbox === false) {
                return $this->readFieldsFallback($filePath);
            }

            $llx    = $bbox->getLlx();
            $lly    = $bbox->getLly();
            $urx    = $bbox->getUrx();
            $ury    = $bbox->getUry();
            $ptToMm = 25.4 / 72.0;

            // Walk /Annots on the first page
            $pageDict    = $page->getPageDictionary();
            $annotsValue = PdfDictionary::get($pageDict, 'Annots');
            $annots      = PdfType::resolve($annotsValue, $parser);

            if (! $annots instanceof PdfArray) {
                return $this->readFieldsFallback($filePath);
            }

            $fields = [];
            foreach ($annots->value as $annotRef) {
                try {
                    $annot = PdfType::resolve($annotRef, $parser);
                    if (! $annot instanceof PdfDictionary) continue;

                    // Only Widget annotations
                    $subtype = PdfType::resolve(PdfDictionary::get($annot, 'Subtype'), $parser);
                    if (! $subtype instanceof PdfName || $subtype->value !== 'Widget') continue;

                    // Field name (/T key)
                    $tVal = PdfType::resolve(PdfDictionary::get($annot, 'T'), $parser);
                    if (! $tVal instanceof PdfString) continue;
                    $name = PdfString::unescape($tVal->value);

                    // /Rect [x1 y1 x2 y2] in PDF points (bottom-left origin)
                    $rectVal = PdfType::resolve(PdfDictionary::get($annot, 'Rect'), $parser);
                    if (! $rectVal instanceof PdfArray || count($rectVal->value) < 4) continue;

                    [$rx1, $ry1, $rx2, $ry2] = array_map(
                        fn($v) => (float) PdfType::resolve($v, $parser)->value,
                        array_slice($rectVal->value, 0, 4)
                    );

                    // Normalise (some PDFs emit x1 > x2 or y1 > y2)
                    [$rx1, $rx2] = [min($rx1, $rx2), max($rx1, $rx2)];
                    [$ry1, $ry2] = [min($ry1, $ry2), max($ry1, $ry2)];

                    [$x, $y, $w, $h] = $this->convertWidgetCoords(
                        $rx1, $ry1, $rx2, $ry2,
                        $llx, $lly, $urx, $ury,
                        $rotation, $ptToMm
                    );

                    $fields[] = [
                        'name' => $name,
                        'x'    => round($x, 2),
                        'y'    => round($y, 2),
                        'w'    => round($w, 2),
                        'h'    => round($h, 2),
                    ];
                } catch (\Throwable) {
                    continue;
                }
            }

            return ! empty($fields) ? $fields : $this->readFieldsFallback($filePath);

        } catch (\Throwable) {
            return $this->readFieldsFallback($filePath);
        }
    }

    /**
     * Convert widget /Rect from PDF space (points, bottom-left origin) to FPDI/FPDF space
     * (mm, top-left origin), accounting for the page's CropBox and rotation.
     *
     * Rotation-aware formulas (derived from FPDI's FpdiTrait transformation matrix):
     *   Rotate=0:   x=(rx1-llx), y=(ury-ry2), w=(rx2-rx1), h=(ry2-ry1)
     *   Rotate=90:  x=(ry1-lly), y=(rx1-llx), w=(ry2-ry1), h=(rx2-rx1)
     *   Rotate=180: x=(urx-rx2), y=(ry1-lly), w=(rx2-rx1), h=(ry2-ry1)
     *   Rotate=270: x=(ury-ry2), y=(urx-rx2), w=(ry2-ry1), h=(rx2-rx1)
     * All values multiplied by ptToMm (25.4/72).
     *
     * @return array{float, float, float, float}  [x, y, w, h] in mm
     */
    private function convertWidgetCoords(
        float $rx1, float $ry1, float $rx2, float $ry2,
        float $llx, float $lly, float $urx, float $ury,
        int   $rotation, float $ptToMm
    ): array {
        switch ($rotation) {
            case 90:
                return [
                    ($ry1 - $lly) * $ptToMm,
                    ($rx1 - $llx) * $ptToMm,
                    ($ry2 - $ry1) * $ptToMm,
                    ($rx2 - $rx1) * $ptToMm,
                ];
            case 180:
                return [
                    ($urx - $rx2) * $ptToMm,
                    ($ry1 - $lly) * $ptToMm,
                    ($rx2 - $rx1) * $ptToMm,
                    ($ry2 - $ry1) * $ptToMm,
                ];
            case 270:
                return [
                    ($ury - $ry2) * $ptToMm,
                    ($urx - $rx2) * $ptToMm,
                    ($ry2 - $ry1) * $ptToMm,
                    ($rx2 - $rx1) * $ptToMm,
                ];
            default: // 0
                return [
                    ($rx1 - $llx) * $ptToMm,
                    ($ury - $ry2) * $ptToMm,
                    ($rx2 - $rx1) * $ptToMm,
                    ($ry2 - $ry1) * $ptToMm,
                ];
        }
    }

    /**
     * Simulate an eligible operator and generate a preview diploma (admin).
     * POST /admin/events/{event}/diploma-simulate
     */
    public function simulate(Request $request, Event $event, \App\Services\DiplomaGeneratorService $generator): StreamedResponse
    {
        abort_if(! $event->diploma_pdf_path || ! Storage::disk('uploads')->exists($event->diploma_pdf_path), 404, 'Template not found.');

        // Create a dummy award record (not persisted)
        $award = new AwardRecord([
            'event_id'  => $event->id,
            'callsign'  => 'M0OCK',
            'award_no'  => 1,
            'mode'      => 'Mixed',
            'issued_at' => now(),
        ]);
        $award->setRelation('event', $event);

        // Render the PDF
        $filename = $generator->renderPdf($event, $award);
        $fullPath = Storage::disk('uploads')->path($filename);

        return response()->streamDownload(
            fn () => print(file_get_contents($fullPath)),
            'simulation_' . $event->slug . '.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /** Fallback: pdftk getDataFields — returns names only, positions all zero. */
    private function readFieldsFallback(string $filePath): array
    {
        try {
            $pdf  = new Pdf($filePath);
            $data = $pdf->getDataFields();
            if (! $data) return [];
            $fields = [];
            foreach ($data as $field) {
                if (! empty($field['FieldName'])) {
                    $fields[] = ['name' => $field['FieldName'], 'x' => 0, 'y' => 0, 'w' => 0, 'h' => 0];
                }
            }
            return $fields;
        } catch (\Throwable) {
            return [];
        }
    }

    // ─── Font management ───────────────────────────────────────────────────────

    /**
     * List custom fonts available for diploma rendering.
     * GET /admin/fonts
     */
    public function listFonts(): JsonResponse
    {
        Storage::disk('uploads')->makeDirectory('fonts');
        $dir   = Storage::disk('uploads')->path('fonts/');
        $fonts = [];
        foreach (glob($dir . '*.php') as $phpFile) {
            $slug  = basename($phpFile, '.php');
            $fonts[] = ['slug' => $slug, 'label' => $slug];
        }
        return response()->json(['fonts' => $fonts]);
    }

    /**
     * Upload a TTF font and convert it to FPDF format.
     * POST /admin/fonts
     */
    public function uploadFont(Request $request): JsonResponse
    {
        // Validation errors are answered by Laravel with a normal 422.
        $request->validate([
            'font' => ['required', 'file', 'max:5120'], // 5 MB
        ]);

        $file         = $request->file('font');
        $originalName = $file->getClientOriginalName();
        $ext          = strtolower($file->getClientOriginalExtension());

        if (! in_array($ext, ['ttf', 'otf'], true)) {
            return response()->json(['error' => 'Only TTF/OTF files are accepted.'], 422);
        }

        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', pathinfo($originalName, PATHINFO_FILENAME)));
        if ($slug === '') {
            return response()->json(['error' => 'Invalid font filename.'], 422);
        }

        ob_start();
        $ttfPath = null;

        try {
            Storage::disk('uploads')->makeDirectory('fonts');
            $fontsDir = Storage::disk('uploads')->path('fonts/');
            $ttfPath  = $fontsDir . $slug . '.' . $ext;
            file_put_contents($ttfPath, file_get_contents($file->getRealPath()));

            $error = $this->convertFontInProcess($ttfPath, $fontsDir, $slug);
        } catch (\Throwable $e) {
            report($e);
            $error = ['Font upload failed. See the application log.', 500];
        } finally {
            ob_end_clean();
        }

        if ($error !== null) {
            // Don't keep a font file that could not be converted.
            if ($ttfPath !== null && is_file($ttfPath)) {
                @unlink($ttfPath);
            }

            [$message, $status] = $error;

            return response()->json(['error' => $message], $status);
        }

        return response()->json(['slug' => $slug, 'label' => $slug]);
    }

    /**
     * Convert a TTF/OTF file to FPDF format (.php + .z) in-process.
     *
     * Calls MakeFont() from the FPDF makefont.php script directly rather than
     * spawning a PHP CLI subprocess — avoids PHP binary path issues on Plesk and
     * other hosting environments where PHP_BINARY is the FPM variant with no CLI
     * equivalent at a predictable path.
     *
     * The makefont.php CLI block is guarded by `PHP_SAPI == 'cli'`, so requiring
     * it from a web request only defines the global functions without executing them.
     * We pre-check font embeddability via TTFParser to avoid the `exit()` inside
     * makefont's Error() function for non-embeddable fonts.
     *
     * Returns null on success, or [message, HTTP status] on failure: 422 when the
     * file itself is the problem (not a font, embedding not allowed), 500 when the
     * conversion fails. Library error details are logged, not returned.
     *
     * @return array{0: string, 1: int}|null
     */
    private function convertFontInProcess(string $ttfPath, string $fontsDir, string $slug): ?array
    {
        $makefontDir = base_path('vendor/setasign/fpdf/makefont');

        // Add makefont dir to include_path so makefont.php's internal bare
        // require('ttfparser.php') resolves to the correct absolute path.
        // Must happen before chdir() so the relative path doesn't point at $fontsDir.
        $origIncludePath = get_include_path();
        set_include_path($makefontDir . PATH_SEPARATOR . $origIncludePath);

        // Load only makefont.php — do NOT require ttfparser.php separately first.
        // makefont.php uses a plain require() (not require_once) for ttfparser.php.
        // If ttfparser.php is already loaded, that bare require() triggers an
        // E_COMPILE_ERROR ("Cannot declare class TTFParser") which is uncatchable and
        // terminates the request with garbage output instead of JSON.
        // By letting makefont.php load ttfparser.php itself on its first call,
        // require_once prevents the double-load on subsequent requests in the same worker.
        require_once $makefontDir . '/makefont.php';

        set_include_path($origIncludePath);

        // Pre-check embeddability using the TTFParser loaded by makefont.php.
        // This avoids makefont's Error()/exit() path for non-embeddable fonts,
        // which would terminate the request before our JSON response is sent.
        try {
            $ttf = new \TTFParser($ttfPath);
            $ttf->Parse();
            if (! $ttf->embeddable) {
                return ['Font license does not allow embedding.', 422];
            }
        } catch (\Throwable $e) {
            report($e);

            return ['Font file could not be parsed. Is it a valid TTF/OTF font?', 422];
        }

        // MakeFont writes output files relative to CWD — chdir to fonts directory.
        $cwd = getcwd();
        chdir($fontsDir);

        try {
            ob_start();
            MakeFont($ttfPath, 'cp1252', true, true);
            ob_end_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            chdir($cwd);
            report($e);

            return ['Font conversion failed. See the application log.', 500];
        } finally {
            chdir($cwd);
        }

        if (! file_exists($fontsDir . $slug . '.php')) {
            return ['Font conversion produced no output. Check font file integrity.', 500];
        }

        return null;
    }

    /**
     * Delete a custom font.
     * DELETE /admin/fonts/{slug}
     */
    public function deleteFont(string $slug): JsonResponse
    {
        // Safety: only allow safe slugs
        if (! preg_match('/^[a-z0-9]+$/', $slug)) {
            abort(422);
        }

        $fontsDir = Storage::disk('uploads')->path('fonts/');
        foreach (['php', 'z', 'ttf', 'otf'] as $ext) {
            $path = $fontsDir . $slug . '.' . $ext;
            if (file_exists($path)) {
                unlink($path);
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Remove the diploma PDF template for an event.
     * DELETE /admin/events/{event}/diploma-template
     */
    public function deleteTemplate(Event $event): JsonResponse
    {
        if ($event->diploma_pdf_path && Storage::disk('uploads')->exists($event->diploma_pdf_path)) {
            Storage::disk('uploads')->delete($event->diploma_pdf_path);
        }

        $event->update(['diploma_pdf_path' => null]);

        return response()->json(['ok' => true]);
    }

    /**
     * Download a generated award diploma PDF (admin access).
     * GET /admin/awards/{award}/diploma-pdf
     */
    public function downloadAwardPdf(AwardRecord $award): StreamedResponse
    {
        abort_if(! $award->pdf_path || ! Storage::disk('uploads')->exists($award->pdf_path), 404, 'PDF not generated yet.');

        $safeCallsign = str_replace('/', '-', $award->callsign);
        $filename = $award->event->slug . '_diploma_' . $safeCallsign . '_' . $award->award_no . '.pdf';

        return Storage::disk('uploads')->download($award->pdf_path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Export all QSOs for an event as ADIF (admin).
     * GET /admin/events/{event}/adif
     */
    public function exportAdif(Event $event): StreamedResponse
    {
        $logs = $event->logs()->with('profile')->get();

        $lines   = [];
        $appName = config('club.name', config('app.name'));
        $lines[] = $appName . ' - ADIF export';
        $programId = Str::slug($appName, '-');
        $lines[] = '<PROGRAMID:' . strlen($programId) . '>' . $programId;
        $lines[] = '<EOH>';
        $lines[] = '';

        foreach ($logs as $log) {
            $callsign = $log->profile?->callsign ?? 'UNKNOWN';
            foreach ($log->qsos as $qso) {
                $lines[] = $this->buildQsoLine($qso, $event->callsign, $callsign);
            }
        }

        $content  = implode("\r\n", $lines);
        $filename = $event->slug . '_all_qsos.adi';

        return response()->streamDownload(
            fn () => print($content),
            $filename,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }

    private function buildQsoLine(\App\Models\Qso $qso, string $stationCallsign, string $operatorCallsign): string
    {
        $fields = [];

        $fields[] = $this->adifField('CALL', $qso->call);
        $fields[] = $this->adifField('STATION_CALLSIGN', $stationCallsign);
        $fields[] = $this->adifField('OPERATOR', $operatorCallsign);

        if ($qso->band)    $fields[] = $this->adifField('BAND',    $qso->band);
        if ($qso->mode)    $fields[] = $this->adifField('MODE',    $qso->mode);
        if ($qso->submode) $fields[] = $this->adifField('SUBMODE', $qso->submode);
        if ($qso->freq)    $fields[] = $this->adifField('FREQ',    (string) $qso->freq);

        if ($qso->qso_date) {
            $fields[] = $this->adifField('QSO_DATE', $qso->qso_date->format('Ymd'));
            $fields[] = $this->adifField('TIME_ON',  $qso->qso_date->format('His'));
        }

        if ($qso->rst_sent)    $fields[] = $this->adifField('RST_SENT',  $qso->rst_sent);
        if ($qso->rst_rcvd)    $fields[] = $this->adifField('RST_RCVD',  $qso->rst_rcvd);
        if ($qso->dxcc) $fields[] = $this->adifField('DXCC',      (string) $qso->dxcc);
        if ($qso->country)     $fields[] = $this->adifField('COUNTRY',   $qso->country);

        $fields[] = '<EOR>';

        return implode(' ', $fields);
    }

    private function adifField(string $name, string $value): string
    {
        return '<' . $name . ':' . strlen($value) . '>' . $value;
    }
}

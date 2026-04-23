<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DxccUpdateController extends Controller
{
    private const CTY_INDEX   = 'https://www.country-files.com/category/big-cty/';
    private const CTY_PATTERN = '/https:\/\/www\.country-files\.com\/bigcty\/download\/\d+\/bigcty-\d+\.zip/';

    public function store(): JsonResponse
    {
        $tempZip = sys_get_temp_dir() . '/bigcty_' . uniqid() . '.zip';
        $tempDir = sys_get_temp_dir() . '/bigcty_' . uniqid();
        $ctyPath = storage_path('app/cty.dat');

        try {
            // 1. Resolve latest ZIP URL from the Big CTY index page
            $html = Http::timeout(10)->get(self::CTY_INDEX)->body();
            preg_match(self::CTY_PATTERN, $html, $matches);

            if (empty($matches)) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Could not resolve the latest Big CTY.dat download URL.',
                ], 502);
            }

            $zipUrl = $matches[0];

            // 2. Download the ZIP
            $response = Http::timeout(60)->get($zipUrl);
            if (! $response->successful()) {
                return response()->json([
                    'ok'      => false,
                    'message' => "Download failed (HTTP {$response->status()}).",
                ], 502);
            }

            file_put_contents($tempZip, $response->body());

            // 3. Extract cty.dat from the ZIP
            $zip = new \ZipArchive();
            if ($zip->open($tempZip) !== true) {
                return response()->json(['ok' => false, 'message' => 'Failed to open ZIP archive.'], 500);
            }

            mkdir($tempDir, 0755, true);
            $zip->extractTo($tempDir);
            $zip->close();

            $ctySource = null;
            $iterator  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tempDir));
            foreach ($iterator as $file) {
                if (strtolower($file->getFilename()) === 'cty.dat') {
                    $ctySource = $file->getPathname();
                    break;
                }
            }

            if (! $ctySource) {
                return response()->json(['ok' => false, 'message' => 'cty.dat not found inside the ZIP.'], 500);
            }

            // 4. Normalise line endings and save to storage
            file_put_contents($ctyPath, str_replace("\r\n", "\n", file_get_contents($ctySource)));

            // 5. Rebuild DxccLookupService::PREFIXES
            Artisan::call('dxcc:build-table', ['--cty' => $ctyPath]);
            $output = trim(Artisan::output());

            return response()->json([
                'ok'      => true,
                'message' => $output ?: 'DXCC prefix table rebuilt successfully.',
                'source'  => $zipUrl,
            ]);

        } catch (\Throwable $e) {
            Log::error('DXCC update failed', ['error' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        } finally {
            if (file_exists($tempZip)) {
                unlink($tempZip);
            }
            if (is_dir($tempDir)) {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tempDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($it as $item) {
                    $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
                }
                rmdir($tempDir);
            }
        }
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Downloads the latest Big CTY.dat from country-files.com and rebuilds
 * DxccLookupService::PREFIXES by delegating to dxcc:build-table.
 *
 * Triggered manually via the admin UI or automatically by the Laravel scheduler.
 */
class DxccUpdate extends Command
{
    protected $signature   = 'dxcc:update';
    protected $description = 'Download the latest Big CTY.dat and rebuild the DXCC prefix table';

    private const CTY_INDEX   = 'https://www.country-files.com/category/big-cty/';
    private const CTY_PATTERN = '/https:\/\/www\.country-files\.com\/bigcty\/download\/\d+\/bigcty-\d+\.zip/';

    public function handle(): int
    {
        $tempZip = sys_get_temp_dir() . '/bigcty_' . uniqid() . '.zip';
        $tempDir = sys_get_temp_dir() . '/bigcty_' . uniqid();
        $ctyPath = storage_path('app/cty.dat');

        try {
            // 1. Resolve latest ZIP URL
            $this->info('Fetching Big CTY.dat index page…');
            $html = Http::timeout(10)->get(self::CTY_INDEX)->body();
            preg_match(self::CTY_PATTERN, $html, $matches);

            if (empty($matches)) {
                $this->error('Could not resolve the latest Big CTY.dat download URL.');
                return self::FAILURE;
            }

            $zipUrl = $matches[0];
            $this->info("Downloading: {$zipUrl}");

            // 2. Download ZIP
            $response = Http::timeout(60)->get($zipUrl);
            if (! $response->successful()) {
                $this->error("Download failed (HTTP {$response->status()}).");
                return self::FAILURE;
            }

            file_put_contents($tempZip, $response->body());

            // 3. Extract cty.dat
            $zip = new \ZipArchive();
            if ($zip->open($tempZip) !== true) {
                $this->error('Failed to open ZIP archive.');
                return self::FAILURE;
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
                $this->error('cty.dat not found inside the ZIP.');
                return self::FAILURE;
            }

            // 4. Normalise CRLF → LF and save
            file_put_contents($ctyPath, str_replace("\r\n", "\n", file_get_contents($ctySource)));
            $this->info('CTY.dat saved to storage.');

            // 5. Rebuild prefix table
            $this->call('dxcc:build-table', ['--cty' => $ctyPath]);

            Log::info('dxcc:update completed successfully', ['source' => $zipUrl]);
            return self::SUCCESS;

        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            Log::error('dxcc:update failed', ['error' => $e->getMessage()]);
            return self::FAILURE;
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

<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Third-party CDN assets must be pinned to an exact version with an SRI hash
 * (src/config/cdn.json, maintained by `make cdn-pin`), and views must not load
 * CDN files any other way.
 */
class CdnPinsTest extends TestCase
{
    private function pins(): array
    {
        return require __DIR__.'/../../config/cdn.php';
    }

    public function test_every_asset_is_pinned_with_sri(): void
    {
        $pins = $this->pins();
        $this->assertNotEmpty($pins);

        foreach ($pins as $name => $a) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $a['version'] ?? '', "$name: exact version");
            $this->assertSame(
                "https://cdn.jsdelivr.net/npm/{$a['package']}@{$a['version']}/{$a['file']}",
                $a['url'] ?? null,
                "$name: url matches package@version/file"
            );
            $this->assertMatchesRegularExpression('#^sha384-[A-Za-z0-9+/]{64}$#', $a['integrity'] ?? '', "$name: sha384 SRI");
        }
    }

    public function test_views_do_not_load_unpinned_cdn_assets(): void
    {
        $views = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(__DIR__.'/../../resources/views')
        );
        foreach ($views as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '#(src|href)="https://(cdn\.jsdelivr\.net|unpkg\.com)/#',
                $src,
                $file->getPathname().': load CDN assets via config(\'cdn.*\') with integrity'
            );
        }
    }
}

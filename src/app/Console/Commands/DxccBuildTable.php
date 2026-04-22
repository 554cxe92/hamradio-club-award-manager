<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Parses the Big CTY.dat country file and dxcc_numbers.php, then rewrites
 * the PREFIXES constant inside DxccLookupService.php.
 *
 * Sources:
 *   src/tests/fixtures/cty.dat          — downloaded by `make cty-fetch`
 *   src/database/data/dxcc_numbers.php  — hand-maintained main-prefix → ARRL DXCC number
 */
class DxccBuildTable extends Command
{
    protected $signature   = 'dxcc:build-table
                                {--cty=   : Path to cty.dat (default: tests/fixtures/cty.dat)}
                                {--dry-run : Print generated array without modifying the file}';

    protected $description = 'Rebuild DxccLookupService::PREFIXES from CTY.dat + dxcc_numbers.php';

    public function handle(): int
    {
        $base    = base_path();
        $ctyPath = $this->option('cty')
            ?: $base . '/tests/fixtures/cty.dat';

        $dxccNumPath = $base . '/database/data/dxcc_numbers.php';
        $servicePath = app_path('Services/DxccLookupService.php');

        // ── Validate inputs ───────────────────────────────────────────────────
        if (! file_exists($ctyPath)) {
            $this->error("CTY.dat not found: $ctyPath");
            $this->line('Run  make cty-fetch  to download it first.');
            return 1;
        }
        if (! file_exists($dxccNumPath)) {
            $this->error("DXCC numbers file not found: $dxccNumPath");
            return 1;
        }
        if (! file_exists($servicePath)) {
            $this->error("DxccLookupService not found: $servicePath");
            return 1;
        }

        // ── Load DXCC number mapping ──────────────────────────────────────────
        /** @var array<string,int> $dxccNumbers  main prefix → ARRL entity number */
        $dxccNumbers = require $dxccNumPath;

        // ── Parse CTY.dat ─────────────────────────────────────────────────────
        $prefixes = $this->parseCty($ctyPath, $dxccNumbers);

        if (empty($prefixes)) {
            $this->error('No prefixes parsed from CTY.dat — aborting.');
            return 1;
        }

        // ── Sort: longest prefix first, then alphabetically ───────────────────
        uksort($prefixes, function (string $a, string $b): int {
            $diff = strlen($b) - strlen($a);
            return $diff !== 0 ? $diff : strcmp($a, $b);
        });

        // ── Build PHP array block ─────────────────────────────────────────────
        $block = $this->buildPhpBlock($prefixes);

        if ($this->option('dry-run')) {
            $this->line($block);
            return 0;
        }

        // ── Rewrite DxccLookupService.php ─────────────────────────────────────
        // Use a line-by-line scanner to find the PREFIXES = [...] block,
        // tracking bracket depth to handle nested brackets in array values.
        $lines  = file($servicePath);
        if ($lines === false) {
            $this->error("Cannot read $servicePath");
            return 1;
        }

        $startLine = null;   // line index of "private const PREFIXES = ["
        $endLine   = null;   // line index of the closing "];"
        $depth     = 0;

        foreach ($lines as $i => $line) {
            if ($startLine === null) {
                if (preg_match('/\b(?:private|protected|public)\s+const\s+PREFIXES\s*=\s*\[/', $line)) {
                    $startLine = $i;
                    $depth     = 1;  // the opening "[" on this line
                }
                continue;
            }
            // Count brackets to find the matching close
            $depth += substr_count($line, '[') - substr_count($line, ']');
            if ($depth <= 0) {
                $endLine = $i;
                break;
            }
        }

        if ($startLine === null || $endLine === null) {
            $this->error('Could not locate the PREFIXES constant in DxccLookupService.php.');
            return 1;
        }

        // Rebuild: keep lines before, insert new block, keep lines after
        $before  = array_slice($lines, 0, $startLine + 1);
        $after   = array_slice($lines, $endLine);
        $updated = implode('', $before) . $block . "\n" . implode('', $after);

        file_put_contents($servicePath, $updated);

        $this->info(sprintf(
            'DxccLookupService::PREFIXES rebuilt: %d prefix entries from %d CTY.dat entities.',
            count($prefixes),
            $this->entityCount
        ));

        return 0;
    }

    // ── Internals ────────────────────────────────────────────────────────────────

    private int $entityCount = 0;

    /**
     * Parse CTY.dat and return flat array: prefix → [dxcc, country, cont, cqz, ituz].
     *
     * @param  array<string,int> $dxccNumbers
     * @return array<string,array{int,string,string,int,int}>
     */
    private function parseCty(string $path, array $dxccNumbers): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            $this->error("Cannot read $path");
            return [];
        }

        $result  = [];       // prefix => [dxcc, country, cont, cqz, ituz]
        $current = null;     // current entity header data

        foreach ($lines as $raw) {
            if ($raw === '' || trim($raw) === '') {
                continue;
            }

            if ($raw[0] !== ' ' && $raw[0] !== "\t") {
                // ── Entity header line ────────────────────────────────────────
                $parts = array_map('trim', explode(':', $raw));
                if (count($parts) < 8) {
                    continue;
                }

                $mainPfx = ltrim(rtrim(trim($parts[7]), ';'), '*');

                // Skip sub-entities (main prefix contains '/')
                if (str_contains($mainPfx, '/')) {
                    $current = null;
                    continue;
                }

                $this->entityCount++;
                $current = [
                    'name'  => $parts[0],
                    'cqz'   => (int) $parts[1],
                    'ituz'  => (int) $parts[2],
                    'cont'  => $parts[3],
                    'main'  => $mainPfx,
                    'dxcc'  => $dxccNumbers[$mainPfx] ?? 0,
                ];
            } else {
                // ── Prefix list continuation line ─────────────────────────────
                if ($current === null) {
                    continue;
                }

                $tokens = preg_split('/[,;]/', $raw);
                if ($tokens === false) {
                    continue;
                }

                foreach ($tokens as $token) {
                    $token = trim($token);
                    if ($token === '') {
                        continue;
                    }

                    // Skip exact callsign entries
                    if ($token[0] === '=') {
                        continue;
                    }

                    // Extract per-prefix CQ zone override: prefix(n)
                    $cqz = $current['cqz'];
                    if (preg_match('/\((\d+)\)/', $token, $m)) {
                        $cqz = (int) $m[1];
                    }

                    // Extract per-prefix ITU zone override: prefix[n]
                    $ituz = $current['ituz'];
                    if (preg_match('/\[(\d+)\]/', $token, $m)) {
                        $ituz = (int) $m[1];
                    }

                    // Strip all modifiers to get clean prefix: (n), [n], {n}, ~, *
                    $prefix = preg_replace('/[\(\[{][^\)\]}]*[\)\]}]/', '', $token) ?? $token;
                    $prefix = str_replace(['~', '*'], '', $prefix);
                    $prefix = rtrim(trim($prefix), ';');

                    if ($prefix === '') {
                        continue;
                    }

                    // Register prefix with entity data (later entries win for duplicates)
                    $result[$prefix] = [
                        $current['dxcc'],
                        $current['name'],
                        $current['cont'],
                        $cqz,
                        $ituz,
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Render the PREFIXES entries as PHP source lines (no outer brackets).
     *
     * @param  array<string,array{int,string,string,int,int}> $prefixes  Already sorted
     */
    private function buildPhpBlock(array $prefixes): string
    {
        $maxLen    = max(array_map('strlen', array_keys($prefixes)));
        $padKey    = $maxLen + 4;  // padding for quoted key + spaces
        $lines     = [];

        foreach ($prefixes as $prefix => [$dxcc, $country, $cont, $cqz, $ituz]) {
            $key     = "'" . $prefix . "'";
            $padded  = str_pad($key, $padKey);
            $lines[] = sprintf(
                '        %s=> [%d, %s, %s, %d, %d],',
                $padded,
                $dxcc,
                str_pad("'" . addslashes($country) . "'", 36),
                "'" . $cont . "'",
                $cqz,
                $ituz
            );
        }

        return implode("\n", $lines);
    }
}

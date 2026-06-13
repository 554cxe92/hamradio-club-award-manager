<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class LoTWService
{
    private const TQSL_IDENT     = 'TQSL V2.8.2 Lib: V2.6 Config: V11.34 AllowDupes: false';
    private const LOTW_UPLOAD_URL = 'https://lotw.arrl.org/lotw/upload';

    // ── Main submission ───────────────────────────────────────────────────────

    public function submit(Event $event): array
    {
        foreach (['lotw_callsign', 'lotw_username', 'lotw_password', 'lotw_cert_path'] as $field) {
            if (empty($event->$field)) {
                throw new \RuntimeException("LoTW configuration incomplete — '{$field}' is missing.");
            }
        }

        $unsyncedLogs = $event->logs()
            ->whereNull('lotw_synced_at')
            ->with('qsos')
            ->get();

        $qsos = $unsyncedLogs->flatMap(fn($log) => $log->qsos)->sortBy('qso_date');

        if ($qsos->isEmpty()) {
            return ['nothing_to_sync' => true];
        }

        $certBinary   = Storage::disk('uploads')->get($event->lotw_cert_path);
        $certPassword = $event->lotw_cert_password ?? '';
        $certData     = $this->parseCert($certBinary, $certPassword);
        $callsign     = strtoupper($event->lotw_callsign);

        $tq8Content = $this->buildTq8($callsign, $certData, $qsos);

        $gzipped = gzencode($tq8Content, 9);
        if ($gzipped === false) {
            throw new \RuntimeException('Failed to gzip-compress tq8 content.');
        }

        // Only mark logs as synced after a confirmed successful upload
        $this->uploadToLoTW($gzipped, $event->lotw_username, $event->lotw_password);

        $syncedAt = now();
        $unsyncedLogs->each->update(['lotw_synced_at' => $syncedAt]);
        $event->update(['lotw_last_sync_at' => $syncedAt]);

        return ['submitted' => $qsos->count(), 'synced_at' => $syncedAt->toISOString()];
    }

    // ── Certificate parsing ───────────────────────────────────────────────────

    private function parseCert(string $certBinary, string $password): array
    {
        $p12 = [];
        if (!openssl_pkcs12_read($certBinary, $p12, $password)) {
            $err = openssl_error_string();
            throw new \RuntimeException('Failed to read LoTW certificate: ' . $err);
        }

        if (!isset($p12['cert'])) {
            throw new \RuntimeException('No certificate found in .p12 file.');
        }

        // Re-export private key with a known internal password
        $pemKey = null;
        if (!openssl_pkey_export($p12['pkey'], $pemKey, 'lotw')) {
            throw new \RuntimeException('Failed to export private key: ' . openssl_error_string());
        }

        // Parse X.509 metadata — DXCC is in ARRL-specific OID 1.3.6.1.4.1.12348.1.4
        $x509 = openssl_x509_parse($p12['cert'], false);
        $dxcc = $x509['extensions']['1.3.6.1.4.1.12348.1.4'] ?? '';

        // Strip PEM headers — the tq8 format embeds raw base64 only
        $certStripped = trim(str_replace(
            ['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----'],
            '',
            trim($p12['cert'])
        ));

        return [
            'pem_key'       => $pemKey,
            'cert_stripped' => $certStripped,
            'dxcc'          => (string) $dxcc,
        ];
    }

    // ── tq8 ADIF builder ──────────────────────────────────────────────────────

    private function buildTq8(string $callsign, array $certData, iterable $qsos): string
    {
        $out = '';

        // File header
        $out .= $this->f('TQSL_IDENT', self::TQSL_IDENT) . "\n\n";

        // tCERT record — embed raw base64 certificate (no PEM headers)
        $cert    = $certData['cert_stripped'];
        $certLen = strlen($cert) + 1; // +1 for trailing newline in field value
        $out .= $this->f('Rec_Type', 'tCERT') . "\n";
        $out .= $this->f('CERT_UID', '1') . "\n";
        $out .= "<CERTIFICATE:{$certLen}>{$cert}\n";
        $out .= "\n<eor>\n\n";

        // tSTATION record
        $out .= $this->f('Rec_Type', 'tSTATION') . "\n";
        $out .= $this->f('STATION_UID', '1') . "\n";
        $out .= $this->f('CERT_UID', '1') . "\n";
        $out .= $this->f('CALL', $callsign) . "\n";
        if ($certData['dxcc'] !== '') {
            $out .= $this->f('DXCC', $certData['dxcc']) . "\n";
        }
        $out .= "<eor>\n\n";

        // tCONTACT records
        foreach ($qsos as $qso) {
            $out .= $this->buildContact($qso, $certData);
        }

        return $out;
    }

    private function buildContact(object $qso, array $certData): string
    {
        $dt   = $qso->qso_date instanceof \DateTimeInterface
              ? $qso->qso_date
              : new \DateTime($qso->qso_date);

        $date = $dt->format('Y-m-d');          // YYYY-MM-DD (length 10)
        $time = $dt->format('H:i:s') . 'Z';   // HH:MM:SSZ  (length 9)
        $call = strtoupper((string) $qso->call);
        $band = strtoupper((string) ($qso->band ?? ''));
        $mode = $this->mapMode((string) ($qso->mode ?? ''), (string) ($qso->submode ?? ''));
        $freq = ($qso->freq && (float) $qso->freq > 0) ? (string) $qso->freq : null;

        // Sign string: concatenate all QSO fields that appear in the ADIF record,
        // in the same order as Wavelog (location fields first, then QSO fields).
        // For non-special DXCC (e.g. Switzerland 206) no country-specific prefixes apply.
        $signStr = '';
        if ($band) $signStr .= $band;
        if ($call) $signStr .= $call;
        if ($freq) $signStr .= $freq;
        if ($mode) $signStr .= $mode;
        $signStr .= $date;
        $signStr .= $time;
        $signStr = strtoupper($signStr);

        $b64Sig      = $this->signData($certData['pem_key'], $signStr);
        $sigFormatted = $this->formatSignature($b64Sig);
        // Length = base64 chars + newlines inserted every 64 chars (Wavelog formula)
        $sigLen = strlen($b64Sig) + intdiv(strlen($b64Sig), 64) + 1;

        $out = '';
        $out .= $this->f('Rec_Type', 'tCONTACT') . "\n";
        $out .= $this->f('STATION_UID', '1') . "\n";
        $out .= $this->f('CALL', $call) . "\n";
        $out .= $this->f('BAND', $band) . "\n";
        $out .= $this->f('MODE', $mode) . "\n";
        if ($freq) {
            $out .= $this->f('FREQ', $freq) . "\n";
        }
        $out .= $this->f('QSO_DATE', $date) . "\n";
        $out .= $this->f('QSO_TIME', $time) . "\n";
        $out .= "<SIGN_LOTW_V2.0:{$sigLen}:6>{$sigFormatted}";
        $out .= $this->f('SIGNDATA', $signStr) . "\n";
        $out .= "<eor>\n\n";

        return $out;
    }

    private function signData(string $pemKey, string $data): string
    {
        $key = openssl_pkey_get_private($pemKey, 'lotw');
        if (!$key) {
            throw new \RuntimeException('Failed to load private key: ' . openssl_error_string());
        }

        if (!openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA1)) {
            throw new \RuntimeException('Failed to sign QSO data: ' . openssl_error_string());
        }

        return base64_encode($signature);
    }

    private function formatSignature(string $b64): string
    {
        $out = '';
        for ($i = 0; $i < strlen($b64); $i += 64) {
            $out .= substr($b64, $i, 64) . "\n";
        }
        return $out;
    }

    private function mapMode(string $mode, string $submode): string
    {
        $mode    = strtoupper($mode);
        $submode = strtoupper($submode);

        if (in_array($mode, ['USB', 'LSB'])) return 'SSB';
        if ($mode === 'PHONE' && $submode)   return $submode;

        return $mode ?: 'SSB';
    }

    // ── Upload ────────────────────────────────────────────────────────────────

    private function uploadToLoTW(string $gzippedContent, string $username, string $password): void
    {
        $response = Http::attach(
            'upfile', $gzippedContent, 'lotw.tq8',
            ['Content-Type' => 'application/octet-stream']
        )->post(self::LOTW_UPLOAD_URL, [
            'callsign' => $username,
            'password' => $password,
        ]);

        $body = $response->body();

        if (!preg_match('/<!-- \.UPL\.\s*accepted -->/', $body)) {
            throw new \RuntimeException('LoTW upload failed: ' . substr($body, 0, 300));
        }
    }

    // ── ADIF generation (plain ADIF export, not tq8) ──────────────────────────

    public function generateAdif(iterable $qsos, string $stationCallsign): string
    {
        $lines   = [];
        $lines[] = $this->f('ADIF_VER', '3.1.0') . ' '
                 . $this->f('PROGRAMID', config('club.name', config('app.name'))) . ' '
                 . '<EOH>';

        foreach ($qsos as $q) {
            $dt   = $q->qso_date instanceof \DateTimeInterface
                  ? $q->qso_date
                  : new \DateTime($q->qso_date);
            $date = $dt->format('Ymd');
            $time = $dt->format('His');
            $band = strtolower((string) ($q->band ?? ''));
            $mode = strtoupper((string) ($q->mode ?? 'SSB'));

            $rec = $this->f('CALL', $q->call) . ' '
                 . $this->f('QSO_DATE', $date) . ' '
                 . $this->f('TIME_ON', $time) . ' '
                 . ($band ? $this->f('BAND', $band) . ' ' : '')
                 . $this->f('MODE', $mode) . ' '
                 . $this->f('STATION_CALLSIGN', strtoupper($stationCallsign)) . ' '
                 . '<EOR>';
            $lines[] = $rec;
        }

        return implode("\n", $lines) . "\n";
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function f(string $tag, string $value): string
    {
        return "<{$tag}:" . strlen($value) . ">{$value}";
    }
}

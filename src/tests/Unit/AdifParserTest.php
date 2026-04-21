<?php

namespace Tests\Unit;

use App\Services\AdifParser;
use PHPUnit\Framework\TestCase;

class AdifParserTest extends TestCase
{
    private AdifParser $parser;

    protected function setUp(): void
    {
        $this->parser = new AdifParser();
    }

    // ── parse() ───────────────────────────────────────────────────────────────

    public function test_parse_basic_record(): void
    {
        $adif = "<ADIF_VER:5>3.1.4\n<EOH>\n<CALL:5>G4XYZ<BAND:3>20M<MODE:3>SSB<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertCount(1, $result['records']);
        $this->assertEquals('G4XYZ', $result['records'][0]['CALL']);
        $this->assertEquals('20M', $result['records'][0]['BAND']);
        $this->assertEquals('SSB', $result['records'][0]['MODE']);
    }

    public function test_parse_multiple_records(): void
    {
        $adif = "<EOH>\n<CALL:5>G4XYZ<EOR>\n<CALL:5>HB9VC<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertCount(2, $result['records']);
        $this->assertEquals('G4XYZ', $result['records'][0]['CALL']);
        $this->assertEquals('HB9VC', $result['records'][1]['CALL']);
    }

    public function test_parse_without_eoh(): void
    {
        $adif = "<CALL:5>G4XYZ<BAND:3>20M<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertCount(1, $result['records']);
        $this->assertEquals('G4XYZ', $result['records'][0]['CALL']);
    }

    public function test_parse_empty_content_returns_no_records(): void
    {
        $result = $this->parser->parse('');

        $this->assertCount(0, $result['records']);
        $this->assertEquals('', $result['header']);
    }

    public function test_parse_field_names_are_uppercased(): void
    {
        $adif = "<EOH>\n<call:5>G4XYZ<band:3>20M<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertArrayHasKey('CALL', $result['records'][0]);
        $this->assertArrayHasKey('BAND', $result['records'][0]);
    }

    public function test_parse_respects_length_specifier(): void
    {
        // Length is 3 but value has trailing content — should only read 3 chars
        $adif = "<EOH>\n<CALL:3>G4X YZ<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertEquals('G4X', $result['records'][0]['CALL']);
    }

    public function test_parse_eor_is_case_insensitive(): void
    {
        $adif = "<EOH>\n<CALL:5>G4XYZ<eor>\n<CALL:5>HB9VC<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertCount(2, $result['records']);
    }

    public function test_parse_crlf_line_endings_normalised(): void
    {
        $adif = "<EOH>\r\n<CALL:5>G4XYZ<EOR>\r\n";

        $result = $this->parser->parse($adif);

        $this->assertCount(1, $result['records']);
        $this->assertEquals('G4XYZ', $result['records'][0]['CALL']);
    }

    public function test_parse_record_with_type_specifier(): void
    {
        // <FIELD:LENGTH:TYPE> format
        $adif = "<EOH>\n<CALL:5:S>G4XYZ<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertEquals('G4XYZ', $result['records'][0]['CALL']);
    }

    public function test_parse_eoh_and_eor_fields_not_stored(): void
    {
        $adif = "<EOH>\n<CALL:5>G4XYZ<EOR>";

        $result = $this->parser->parse($adif);

        $this->assertArrayNotHasKey('EOH', $result['records'][0]);
        $this->assertArrayNotHasKey('EOR', $result['records'][0]);
    }

    // ── adifDateToDateTime() ──────────────────────────────────────────────────

    public function test_adif_date_parses_basic_date(): void
    {
        $dt = $this->parser->adifDateToDateTime('20250101', '1200');

        $this->assertNotNull($dt);
        $this->assertEquals('2025-01-01T12:00:00+00:00', $dt->format(\DateTime::ATOM));
    }

    public function test_adif_date_parses_hhmmss_time(): void
    {
        $dt = $this->parser->adifDateToDateTime('20250615', '143045');

        $this->assertNotNull($dt);
        $this->assertEquals('2025-06-15T14:30:45+00:00', $dt->format(\DateTime::ATOM));
    }

    public function test_adif_date_pads_missing_seconds(): void
    {
        $dt = $this->parser->adifDateToDateTime('20250101', '1200');

        $this->assertNotNull($dt);
        $this->assertEquals('00', $dt->format('s'));
    }

    public function test_adif_date_empty_time_defaults_to_midnight(): void
    {
        $dt = $this->parser->adifDateToDateTime('20250101', '');

        $this->assertNotNull($dt);
        $this->assertEquals('2025-01-01T00:00:00+00:00', $dt->format(\DateTime::ATOM));
    }

    public function test_adif_date_too_short_returns_null(): void
    {
        $dt = $this->parser->adifDateToDateTime('202501');

        $this->assertNull($dt);
    }

    // ── normalizeMode() ───────────────────────────────────────────────────────

    public function test_normalize_mode_lsb_becomes_ssb(): void
    {
        $result = $this->parser->normalizeMode('LSB');

        $this->assertEquals('SSB', $result['mode']);
        $this->assertEquals('LSB', $result['submode']);
    }

    public function test_normalize_mode_usb_becomes_ssb(): void
    {
        $result = $this->parser->normalizeMode('USB');

        $this->assertEquals('SSB', $result['mode']);
        $this->assertEquals('USB', $result['submode']);
    }

    public function test_normalize_mode_mfsk_ft4_becomes_ft4(): void
    {
        $result = $this->parser->normalizeMode('MFSK', 'FT4');

        $this->assertEquals('FT4', $result['mode']);
        $this->assertEquals('FT4', $result['submode']);
    }

    public function test_normalize_mode_mfsk_without_ft4_stays_mfsk(): void
    {
        $result = $this->parser->normalizeMode('MFSK', 'JS8');

        $this->assertEquals('MFSK', $result['mode']);
        $this->assertEquals('JS8', $result['submode']);
    }

    public function test_normalize_mode_passes_through_uppercased(): void
    {
        $result = $this->parser->normalizeMode('ft8');

        $this->assertEquals('FT8', $result['mode']);
        $this->assertNull($result['submode']);
    }

    public function test_normalize_mode_null_returns_null_mode(): void
    {
        $result = $this->parser->normalizeMode(null);

        $this->assertNull($result['mode']);
        $this->assertNull($result['submode']);
    }

    public function test_normalize_mode_submode_is_uppercased(): void
    {
        $result = $this->parser->normalizeMode('CW', 'cw');

        $this->assertEquals('CW', $result['mode']);
        $this->assertEquals('CW', $result['submode']);
    }

    // ── computeStats() ───────────────────────────────────────────────────────

    public function test_compute_stats_counts_modes_and_bands(): void
    {
        $records = [
            ['MODE' => 'SSB', 'BAND' => '20M', 'CALL' => 'G4XYZ'],
            ['MODE' => 'CW',  'BAND' => '40M', 'CALL' => 'HB9VC'],
            ['MODE' => 'SSB', 'BAND' => '20M', 'CALL' => 'DK1A'],
        ];

        $stats = $this->parser->computeStats($records);

        $this->assertEquals(3, $stats['total']);
        $this->assertEquals(2, $stats['byMode']['SSB']);
        $this->assertEquals(1, $stats['byMode']['CW']);
        $this->assertEquals(2, $stats['byBand']['20M']);
        $this->assertEquals(1, $stats['byBand']['40M']);
        $this->assertEquals(3, $stats['uniqueCallsigns']);
    }

    public function test_compute_stats_counts_unique_callsigns_case_insensitive(): void
    {
        $records = [
            ['MODE' => 'SSB', 'BAND' => '20M', 'CALL' => 'g4xyz'],
            ['MODE' => 'CW',  'BAND' => '40M', 'CALL' => 'G4XYZ'],
        ];

        $stats = $this->parser->computeStats($records);

        $this->assertEquals(1, $stats['uniqueCallsigns']);
    }

    public function test_compute_stats_counts_unique_dxcc_entities(): void
    {
        $records = [
            ['MODE' => 'SSB', 'BAND' => '20M', 'CALL' => 'G4XYZ',  'DXCC' => '223'],
            ['MODE' => 'CW',  'BAND' => '40M', 'CALL' => 'HB9VC',  'DXCC' => '287'],
            ['MODE' => 'FT8', 'BAND' => '20M', 'CALL' => 'DK1ABC', 'DXCC' => '223'],
        ];

        $stats = $this->parser->computeStats($records);

        $this->assertEquals(2, $stats['uniqueEntities']);
    }

    public function test_compute_stats_falls_back_to_country_for_entity(): void
    {
        $records = [
            ['MODE' => 'SSB', 'BAND' => '20M', 'CALL' => 'G4XYZ', 'COUNTRY' => 'England'],
            ['MODE' => 'CW',  'BAND' => '40M', 'CALL' => 'HB9VC', 'COUNTRY' => 'Switzerland'],
        ];

        $stats = $this->parser->computeStats($records);

        $this->assertEquals(2, $stats['uniqueEntities']);
    }

    public function test_compute_stats_uses_submode_over_mode(): void
    {
        $records = [
            ['MODE' => 'SSB', 'SUBMODE' => 'USB', 'BAND' => '20M', 'CALL' => 'G4XYZ'],
        ];

        $stats = $this->parser->computeStats($records);

        $this->assertArrayHasKey('USB', $stats['byMode']);
        $this->assertArrayNotHasKey('SSB', $stats['byMode']);
    }

    public function test_compute_stats_empty_records(): void
    {
        $stats = $this->parser->computeStats([]);

        $this->assertEquals(0, $stats['total']);
        $this->assertEmpty($stats['byMode']);
        $this->assertEmpty($stats['byBand']);
        $this->assertEquals(0, $stats['uniqueEntities']);
        $this->assertEquals(0, $stats['uniqueCallsigns']);
    }
}

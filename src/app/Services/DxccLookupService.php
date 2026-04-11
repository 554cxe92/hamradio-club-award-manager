<?php

namespace App\Services;

use App\Models\Qso;
use App\Models\SwlEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Looks up DXCC entity data for a callsign.
 *
 * Primary:  Club Log free DXCC API (requires internet access from the container).
 * Fallback: Bundled static prefix table covering all major DXCC entities.
 *
 * Results are cached per-callsign for 30 days.
 */
class DxccLookupService
{
    private const API_URL   = 'https://secure.clublog.org/dxcc.php?call=%s&full=1';
    private const CACHE_TTL = 86400 * 30;
    private const TIMEOUT   = 5;

    // ── Static prefix table ────────────────────────────────────────────────────
    // Format: prefix => [dxcc, country, cont, cqz, ituz]
    // Longer/more-specific prefixes must appear before shorter/general ones
    // because the lookup tries longest match first.
    private const PREFIXES = [
        // ── Europe ────────────────────────────────────────────────────────────
        'HB0'  => [259, 'Liechtenstein',       'EU', 14, 28],
        'HB'   => [287, 'Switzerland',          'EU', 14, 28],
        'DL'   => [230, 'Germany',              'EU', 14, 28],
        'DA'   => [230, 'Germany',              'EU', 14, 28],
        'DB'   => [230, 'Germany',              'EU', 14, 28],
        'DC'   => [230, 'Germany',              'EU', 14, 28],
        'DD'   => [230, 'Germany',              'EU', 14, 28],
        'DE'   => [230, 'Germany',              'EU', 14, 28],
        'DF'   => [230, 'Germany',              'EU', 14, 28],
        'DG'   => [230, 'Germany',              'EU', 14, 28],
        'DH'   => [230, 'Germany',              'EU', 14, 28],
        'DJ'   => [230, 'Germany',              'EU', 14, 28],
        'DK'   => [230, 'Germany',              'EU', 14, 28],
        'DM'   => [230, 'Germany',              'EU', 14, 28],
        'DN'   => [230, 'Germany',              'EU', 14, 28],
        'DO'   => [230, 'Germany',              'EU', 14, 28],
        'DP'   => [230, 'Germany',              'EU', 14, 28],
        'DQ'   => [230, 'Germany',              'EU', 14, 28],
        'DR'   => [230, 'Germany',              'EU', 14, 28],
        'OE'   => [206, 'Austria',              'EU', 15, 28],
        'EA9'  => [32,  'Ceuta & Melilla',      'AF', 14, 37],
        'EA8'  => [29,  'Canary Islands',       'AF', 33, 37],
        'EA6'  => [21,  'Balearic Islands',     'EU', 14, 27],
        'EB6'  => [21,  'Balearic Islands',     'EU', 14, 27],
        'EA'   => [281, 'Spain',                'EU', 14, 27],
        'EB'   => [281, 'Spain',                'EU', 14, 27],
        'EC'   => [281, 'Spain',                'EU', 14, 27],
        'ED'   => [281, 'Spain',                'EU', 14, 27],
        'EE'   => [281, 'Spain',                'EU', 14, 27],
        'EF'   => [281, 'Spain',                'EU', 14, 27],
        'EG'   => [281, 'Spain',                'EU', 14, 27],
        'EH'   => [281, 'Spain',                'EU', 14, 27],
        'CT3'  => [256, 'Madeira Islands',      'AF', 33, 36],
        'CR3'  => [256, 'Madeira Islands',      'AF', 33, 36],
        'CU'   => [149, 'Azores',               'EU', 14, 36],
        'CT'   => [272, 'Portugal',             'EU', 14, 37],
        'CR'   => [272, 'Portugal',             'EU', 14, 37],
        'CS'   => [272, 'Portugal',             'EU', 14, 37],
        'F'    => [227, 'France',               'EU', 14, 27],
        'TM'   => [227, 'France',               'EU', 14, 27],
        'TK'   => [214, 'Corsica',              'EU', 15, 28],
        'IG9'  => [246, 'African Italy',        'AF', 33, 37],
        'IH9'  => [246, 'African Italy',        'AF', 33, 37],
        'IS0'  => [225, 'Sardinia',             'EU', 15, 28],
        'IM0'  => [225, 'Sardinia',             'EU', 15, 28],
        'I'    => [248, 'Italy',                'EU', 15, 28],
        'GD'   => [232, 'Isle of Man',          'EU', 14, 27],
        'MD'   => [232, 'Isle of Man',          'EU', 14, 27],
        'GI'   => [265, 'Northern Ireland',     'EU', 14, 27],
        'MI'   => [265, 'Northern Ireland',     'EU', 14, 27],
        'GJ'   => [122, 'Jersey',               'EU', 14, 27],
        'MJ'   => [122, 'Jersey',               'EU', 14, 27],
        'GM'   => [279, 'Scotland',             'EU', 14, 27],
        'MM'   => [279, 'Scotland',             'EU', 14, 27],
        'GU'   => [106, 'Guernsey',             'EU', 14, 27],
        'MU'   => [106, 'Guernsey',             'EU', 14, 27],
        'GW'   => [294, 'Wales',                'EU', 14, 27],
        'MW'   => [294, 'Wales',                'EU', 14, 27],
        'G'    => [223, 'England',              'EU', 14, 27],
        'M'    => [223, 'England',              'EU', 14, 27],
        '2E'   => [223, 'England',              'EU', 14, 27],
        'EI'   => [245, 'Ireland',              'EU', 14, 27],
        'ON'   => [209, 'Belgium',              'EU', 14, 27],
        'OO'   => [209, 'Belgium',              'EU', 14, 27],
        'OP'   => [209, 'Belgium',              'EU', 14, 27],
        'OQ'   => [209, 'Belgium',              'EU', 14, 27],
        'OR'   => [209, 'Belgium',              'EU', 14, 27],
        'OS'   => [209, 'Belgium',              'EU', 14, 27],
        'OT'   => [209, 'Belgium',              'EU', 14, 27],
        'LX'   => [254, 'Luxembourg',           'EU', 14, 27],
        'PA'   => [263, 'Netherlands',          'EU', 14, 27],
        'PB'   => [263, 'Netherlands',          'EU', 14, 27],
        'PC'   => [263, 'Netherlands',          'EU', 14, 27],
        'PD'   => [263, 'Netherlands',          'EU', 14, 27],
        'PE'   => [263, 'Netherlands',          'EU', 14, 27],
        'PF'   => [263, 'Netherlands',          'EU', 14, 27],
        'PG'   => [263, 'Netherlands',          'EU', 14, 27],
        'PH'   => [263, 'Netherlands',          'EU', 14, 27],
        'PI'   => [263, 'Netherlands',          'EU', 14, 27],
        'SM'   => [284, 'Sweden',               'EU', 18, 26],
        'SA'   => [284, 'Sweden',               'EU', 18, 26],
        'SB'   => [284, 'Sweden',               'EU', 18, 26],
        'SC'   => [284, 'Sweden',               'EU', 18, 26],
        'SD'   => [284, 'Sweden',               'EU', 18, 26],
        'SE'   => [284, 'Sweden',               'EU', 18, 26],
        'SF'   => [284, 'Sweden',               'EU', 18, 26],
        'SG'   => [284, 'Sweden',               'EU', 18, 26],
        'SH'   => [284, 'Sweden',               'EU', 18, 26],
        'SI'   => [284, 'Sweden',               'EU', 18, 26],
        'SJ'   => [284, 'Sweden',               'EU', 18, 26],
        'SK'   => [284, 'Sweden',               'EU', 18, 26],
        'SL'   => [284, 'Sweden',               'EU', 18, 26],
        'SN'   => [269, 'Poland',               'EU', 15, 28],
        'SO'   => [269, 'Poland',               'EU', 15, 28],
        'SP'   => [269, 'Poland',               'EU', 15, 28],
        'SQ'   => [269, 'Poland',               'EU', 15, 28],
        'SR'   => [269, 'Poland',               'EU', 15, 28],
        'OH0'  => [5,   'Aland Islands',        'EU', 18, 18],
        'OG0'  => [5,   'Aland Islands',        'EU', 18, 18],
        'OH'   => [224, 'Finland',              'EU', 18, 18],
        'OG'   => [224, 'Finland',              'EU', 18, 18],
        'OI'   => [224, 'Finland',              'EU', 18, 18],
        'OX'   => [237, 'Greenland',            'NA', 40, 75],
        'OY'   => [222, 'Faroe Islands',        'EU', 14, 18],
        'OZ'   => [221, 'Denmark',              'EU', 14, 18],
        '5P'   => [221, 'Denmark',              'EU', 14, 18],
        '5Q'   => [221, 'Denmark',              'EU', 14, 18],
        'JW'   => [259, 'Svalbard & Bear Island','EU', 40, 18],
        'JX'   => [118, 'Jan Mayen',            'EU', 40, 18],
        'LA'   => [266, 'Norway',               'EU', 14, 18],
        'LB'   => [266, 'Norway',               'EU', 14, 18],
        'LC'   => [266, 'Norway',               'EU', 14, 18],
        'LD'   => [266, 'Norway',               'EU', 14, 18],
        'LE'   => [266, 'Norway',               'EU', 14, 18],
        'LF'   => [266, 'Norway',               'EU', 14, 18],
        'LG'   => [266, 'Norway',               'EU', 14, 18],
        'LH'   => [266, 'Norway',               'EU', 14, 18],
        'LI'   => [266, 'Norway',               'EU', 14, 18],
        'LJ'   => [266, 'Norway',               'EU', 14, 18],
        'LK'   => [266, 'Norway',               'EU', 14, 18],
        'LL'   => [266, 'Norway',               'EU', 14, 18],
        'LM'   => [266, 'Norway',               'EU', 14, 18],
        'LN'   => [266, 'Norway',               'EU', 14, 18],
        'TF'   => [242, 'Iceland',              'EU', 40, 17],
        'HA'   => [239, 'Hungary',              'EU', 15, 28],
        'HG'   => [239, 'Hungary',              'EU', 15, 28],
        'OK'   => [503, 'Czech Republic',       'EU', 15, 28],
        'OL'   => [503, 'Czech Republic',       'EU', 15, 28],
        'OM'   => [504, 'Slovak Republic',      'EU', 15, 28],
        'YO'   => [275, 'Romania',              'EU', 20, 28],
        'YP'   => [275, 'Romania',              'EU', 20, 28],
        'YQ'   => [275, 'Romania',              'EU', 20, 28],
        'YR'   => [275, 'Romania',              'EU', 20, 28],
        'LY'   => [146, 'Lithuania',            'EU', 15, 29],
        'YL'   => [145, 'Latvia',               'EU', 15, 29],
        'ES'   => [52,  'Estonia',              'EU', 15, 29],
        'LZ'   => [212, 'Bulgaria',             'EU', 20, 28],
        'Z3'   => [502, 'North Macedonia',      'EU', 15, 28],
        'Z6'   => [522, 'Kosovo',               'EU', 15, 28],
        'YU'   => [296, 'Serbia',               'EU', 15, 28],
        'YT'   => [296, 'Serbia',               'EU', 15, 28],
        '4O'   => [514, 'Montenegro',           'EU', 15, 28],
        'E7'   => [501, 'Bosnia-Herzegovina',   'EU', 15, 28],
        '9A'   => [497, 'Croatia',              'EU', 15, 28],
        'S5'   => [499, 'Slovenia',             'EU', 15, 28],
        'SV9'  => [40,  'Crete',                'EU', 20, 28],
        'SV5'  => [45,  'Dodecanese',           'EU', 20, 28],
        'J4'   => [180, 'Mount Athos',          'EU', 20, 28],
        'SV'   => [236, 'Greece',               'EU', 20, 28],
        'ZA'   => [7,   'Albania',              'EU', 15, 28],
        'ZB'   => [233, 'Gibraltar',            'EU', 14, 37],
        'HV'   => [295, 'Vatican City',         'EU', 15, 28],
        'T7'   => [278, 'San Marino',           'EU', 15, 28],
        '3A'   => [260, 'Monaco',               'EU', 14, 27],
        'C3'   => [203, 'Andorra',              'EU', 14, 27],
        'TA'   => [390, 'Turkey',               'AS', 20, 29],
        'TC'   => [390, 'Turkey',               'AS', 20, 29],
        'YK'   => [388, 'Syria',                'AS', 20, 39],
        'OD'   => [354, 'Lebanon',              'AS', 20, 39],
        'JY'   => [348, 'Jordan',               'AS', 20, 39],
        '4X'   => [336, 'Israel',               'AS', 20, 39],
        '4Z'   => [336, 'Israel',               'AS', 20, 39],
        'A4'   => [370, 'Oman',                 'AS', 21, 39],
        'A6'   => [391, 'United Arab Emirates', 'AS', 21, 39],
        'A7'   => [376, 'Qatar',                'AS', 21, 39],
        'A9'   => [304, 'Bahrain',              'AS', 21, 39],
        'HZ'   => [378, 'Saudi Arabia',         'AS', 21, 39],
        '7Z'   => [378, 'Saudi Arabia',         'AS', 21, 39],
        'AP'   => [138, 'Pakistan',             'AS', 21, 41],
        '9K'   => [348, 'Kuwait',               'AS', 21, 39],
        'YI'   => [333, 'Iraq',                 'AS', 21, 39],
        'EP'   => [330, 'Iran',                 'AS', 21, 40],
        'EK'   => [14,  'Armenia',              'AS', 21, 29],
        'EW'   => [27,  'Belarus',              'EU', 16, 29],
        'EU'   => [27,  'Belarus',              'EU', 16, 29],
        'EX'   => [135, 'Kyrgyzstan',           'AS', 17, 30],
        'EY'   => [262, 'Tajikistan',           'AS', 17, 30],
        'EZ'   => [280, 'Turkmenistan',         'AS', 17, 30],
        'UN'   => [130, 'Kazakhstan',           'AS', 17, 30],
        'UO'   => [130, 'Kazakhstan',           'AS', 17, 30],
        'UP'   => [130, 'Kazakhstan',           'AS', 17, 30],
        'UQ'   => [130, 'Kazakhstan',           'AS', 17, 30],
        'UR'   => [288, 'Ukraine',              'EU', 16, 29],
        'US'   => [288, 'Ukraine',              'EU', 16, 29],
        'UT'   => [288, 'Ukraine',              'EU', 16, 29],
        'UV'   => [288, 'Ukraine',              'EU', 16, 29],
        'UW'   => [288, 'Ukraine',              'EU', 16, 29],
        'UX'   => [288, 'Ukraine',              'EU', 16, 29],
        'UY'   => [288, 'Ukraine',              'EU', 16, 29],
        'UZ'   => [288, 'Ukraine',              'EU', 16, 29],
        'EM'   => [288, 'Ukraine',              'EU', 16, 29],
        'EN'   => [288, 'Ukraine',              'EU', 16, 29],
        'EO'   => [288, 'Ukraine',              'EU', 16, 29],
        'UA2'  => [126, 'Kaliningrad',          'EU', 15, 29],
        'RA2'  => [126, 'Kaliningrad',          'EU', 15, 29],
        'UA9'  => [15,  'Asiatic Russia',       'AS', 17, 30],
        'UA0'  => [15,  'Asiatic Russia',       'AS', 17, 30],
        'R9'   => [15,  'Asiatic Russia',       'AS', 17, 30],
        'R8'   => [15,  'Asiatic Russia',       'AS', 17, 30],
        'R0'   => [15,  'Asiatic Russia',       'AS', 17, 30],
        'UA'   => [54,  'European Russia',      'EU', 16, 29],
        'RA'   => [54,  'European Russia',      'EU', 16, 29],
        'RB'   => [54,  'European Russia',      'EU', 16, 29],
        'RC'   => [54,  'European Russia',      'EU', 16, 29],
        'RD'   => [54,  'European Russia',      'EU', 16, 29],
        'RE'   => [54,  'European Russia',      'EU', 16, 29],
        'RF'   => [54,  'European Russia',      'EU', 16, 29],
        'RG'   => [54,  'European Russia',      'EU', 16, 29],
        'RH'   => [54,  'European Russia',      'EU', 16, 29],
        'RI'   => [54,  'European Russia',      'EU', 16, 29],
        'RJ'   => [54,  'European Russia',      'EU', 16, 29],
        'RK'   => [54,  'European Russia',      'EU', 16, 29],
        'RL'   => [54,  'European Russia',      'EU', 16, 29],
        'RM'   => [54,  'European Russia',      'EU', 16, 29],
        'RN'   => [54,  'European Russia',      'EU', 16, 29],
        'RO'   => [54,  'European Russia',      'EU', 16, 29],
        'RP'   => [54,  'European Russia',      'EU', 16, 29],
        'RQ'   => [54,  'European Russia',      'EU', 16, 29],
        'RR'   => [54,  'European Russia',      'EU', 16, 29],
        'RS'   => [54,  'European Russia',      'EU', 16, 29],
        'RT'   => [54,  'European Russia',      'EU', 16, 29],
        'RU'   => [54,  'European Russia',      'EU', 16, 29],
        'RV'   => [54,  'European Russia',      'EU', 16, 29],
        'RW'   => [54,  'European Russia',      'EU', 16, 29],
        'RX'   => [54,  'European Russia',      'EU', 16, 29],
        'RY'   => [54,  'European Russia',      'EU', 16, 29],
        'RZ'   => [54,  'European Russia',      'EU', 16, 29],
        'ER'   => [179, 'Moldova',              'EU', 16, 29],
        'HS'   => [386, 'Thailand',             'AS', 26, 49],
        'E2'   => [386, 'Thailand',             'AS', 26, 49],
        'VU7'  => [11,  'Andaman & Nicobar',    'AS', 26, 49],
        'VU'   => [324, 'India',                'AS', 22, 41],
        'AT'   => [324, 'India',                'AS', 22, 41],
        'AP'   => [138, 'Pakistan',             'AS', 21, 41],
        'A5'   => [370, 'Bhutan',               'AS', 26, 41],
        '9N'   => [369, 'Nepal',                'AS', 26, 42],
        'S2'   => [305, 'Bangladesh',           'AS', 26, 41],
        '4S'   => [315, 'Sri Lanka',            'AS', 26, 41],
        '8Q'   => [159, 'Maldives',             'AS', 26, 41],
        'JA'   => [339, 'Japan',                'AS', 25, 45],
        'JB'   => [339, 'Japan',                'AS', 25, 45],
        'JC'   => [339, 'Japan',                'AS', 25, 45],
        'JD1'  => [177, 'Minami Torishima',     'OC', 27, 90],
        'HL'   => [137, 'South Korea',          'AS', 25, 44],
        'DS'   => [137, 'South Korea',          'AS', 25, 44],
        'DT'   => [137, 'South Korea',          'AS', 25, 44],
        'BY'   => [318, 'China',                'AS', 24, 44],
        'BA'   => [318, 'China',                'AS', 24, 44],
        'BT'   => [318, 'China',                'AS', 24, 44],
        'BD'   => [318, 'China',                'AS', 24, 44],
        'BG'   => [318, 'China',                'AS', 24, 44],
        'BH'   => [318, 'China',                'AS', 24, 44],
        'BI'   => [318, 'China',                'AS', 24, 44],
        'BJ'   => [318, 'China',                'AS', 24, 44],
        'BK'   => [318, 'China',                'AS', 24, 44],
        'BL'   => [318, 'China',                'AS', 24, 44],
        'BM'   => [318, 'China',                'AS', 24, 44],
        'BN'   => [318, 'China',                'AS', 24, 44],
        'BO'   => [318, 'China',                'AS', 24, 44],
        'BP'   => [318, 'China',                'AS', 24, 44],
        'BQ'   => [318, 'China',                'AS', 24, 44],
        'BR'   => [318, 'China',                'AS', 24, 44],
        'BS'   => [318, 'China',                'AS', 24, 44],
        'BU'   => [318, 'China',                'AS', 24, 44],
        'BV'   => [386, 'Taiwan',               'AS', 24, 44],
        'JT'   => [363, 'Mongolia',             'AS', 23, 32],
        'JV'   => [363, 'Mongolia',             'AS', 23, 32],
        'UK'   => [292, 'Uzbekistan',           'AS', 17, 30],
        'UJ'   => [292, 'Uzbekistan',           'AS', 17, 30],
        'XW'   => [143, 'Laos',                 'AS', 26, 49],
        'XU'   => [312, 'Cambodia',             'AS', 26, 49],
        'XV'   => [293, 'Vietnam',              'AS', 26, 49],
        'XZ'   => [309, 'Myanmar',              'AS', 26, 49],
        'YB'   => [327, 'Indonesia',            'OC', 28, 54],
        'YC'   => [327, 'Indonesia',            'OC', 28, 54],
        'YD'   => [327, 'Indonesia',            'OC', 28, 54],
        'YE'   => [327, 'Indonesia',            'OC', 28, 54],
        'YF'   => [327, 'Indonesia',            'OC', 28, 54],
        'YG'   => [327, 'Indonesia',            'OC', 28, 54],
        'YH'   => [327, 'Indonesia',            'OC', 28, 54],
        'YI'   => [333, 'Iraq',                 'AS', 21, 39],
        'DU'   => [375, 'Philippines',          'OC', 27, 50],
        'DW'   => [375, 'Philippines',          'OC', 27, 50],
        'DX'   => [375, 'Philippines',          'OC', 27, 50],
        'DY'   => [375, 'Philippines',          'OC', 27, 50],
        'DZ'   => [375, 'Philippines',          'OC', 27, 50],
        '4F'   => [375, 'Philippines',          'OC', 27, 50],
        '4G'   => [375, 'Philippines',          'OC', 27, 50],
        'V8'   => [345, 'Brunei Darussalam',    'OC', 28, 54],
        '9V'   => [381, 'Singapore',            'AS', 28, 54],
        '9M2'  => [299, 'West Malaysia',        'AS', 28, 54],
        '9M6'  => [46,  'East Malaysia/Sabah',  'OC', 28, 54],
        '9M8'  => [46,  'East Malaysia/Sabah',  'OC', 28, 54],
        '9M'   => [299, 'West Malaysia',        'AS', 28, 54],
        'XX9'  => [152, 'Macao',                'AS', 24, 44],
        'VR'   => [321, 'Hong Kong',            'AS', 24, 44],

        // ── North America ──────────────────────────────────────────────────────
        'VE'   => [1,   'Canada',               'NA',  1,  2],
        'VA'   => [1,   'Canada',               'NA',  1,  2],
        'VY'   => [1,   'Canada',               'NA',  1,  2],
        'VO'   => [1,   'Canada',               'NA',  1,  2],
        'KL'   => [6,   'Alaska',               'NA',  1,  1],
        'AL'   => [6,   'Alaska',               'NA',  1,  1],
        'NL'   => [6,   'Alaska',               'NA',  1,  1],
        'WL'   => [6,   'Alaska',               'NA',  1,  1],
        'KG4'  => [105, 'Guantanamo Bay',       'NA',  8, 11],
        'KH0'  => [166, 'Mariana Islands',      'OC', 27, 64],
        'KH1'  => [20,  'Baker & Howland Is.',  'OC', 31, 61],
        'KH2'  => [103, 'Guam',                 'OC', 27, 64],
        'KH3'  => [166, 'Johnston Island',      'OC', 31, 62],
        'KH4'  => [174, 'Midway Island',        'OC', 31, 61],
        'KH5'  => [172, 'Palmyra & Jarvis Is.', 'OC', 31, 61],
        'KH6'  => [110, 'Hawaii',               'OC', 31, 61],
        'KH7K' => [168, 'Kure Island',          'OC', 31, 61],
        'KH8'  => [9,   'American Samoa',       'OC', 32, 62],
        'KH9'  => [301, 'Wake Island',          'OC', 31, 65],
        'KP1'  => [182, 'Navassa Island',       'NA',  8, 11],
        'KP2'  => [285, 'Virgin Islands',       'NA',  8, 11],
        'KP4'  => [202, 'Puerto Rico',          'NA',  8, 11],
        'KP5'  => [167, 'Desecheo Island',      'NA',  8, 11],
        'K'    => [291, 'United States',        'NA',  5,  6],
        'W'    => [291, 'United States',        'NA',  5,  6],
        'N'    => [291, 'United States',        'NA',  5,  6],
        'AA'   => [291, 'United States',        'NA',  5,  6],
        'AB'   => [291, 'United States',        'NA',  5,  6],
        'AC'   => [291, 'United States',        'NA',  5,  6],
        'AD'   => [291, 'United States',        'NA',  5,  6],
        'AE'   => [291, 'United States',        'NA',  5,  6],
        'AF'   => [291, 'United States',        'NA',  5,  6],
        'AG'   => [291, 'United States',        'NA',  5,  6],
        'AH'   => [291, 'United States',        'NA',  5,  6],
        'AI'   => [291, 'United States',        'NA',  5,  6],
        'AJ'   => [291, 'United States',        'NA',  5,  6],
        'AK'   => [291, 'United States',        'NA',  5,  6],
        'AL'   => [6,   'Alaska',               'NA',  1,  1], // already above, kept for clarity
        'XE'   => [50,  'Mexico',               'NA',  6,  7],
        'XF'   => [50,  'Mexico',               'NA',  6,  7],
        'XA'   => [50,  'Mexico',               'NA',  6,  7],
        'XB'   => [50,  'Mexico',               'NA',  6,  7],
        'XC'   => [50,  'Mexico',               'NA',  6,  7],
        'XD'   => [50,  'Mexico',               'NA',  6,  7],
        'TG'   => [76,  'Guatemala',            'NA',  7, 11],
        'TD'   => [76,  'Guatemala',            'NA',  7, 11],
        'YS'   => [74,  'El Salvador',          'NA',  7, 11],
        'HU'   => [74,  'El Salvador',          'NA',  7, 11],
        'HR'   => [80,  'Honduras',             'NA',  7, 11],
        'HQ'   => [80,  'Honduras',             'NA',  7, 11],
        'YN'   => [86,  'Nicaragua',            'NA',  7, 11],
        'H6'   => [86,  'Nicaragua',            'NA',  7, 11],
        'H7'   => [86,  'Nicaragua',            'NA',  7, 11],
        'TI'   => [88,  'Costa Rica',           'NA',  7, 11],
        'TE'   => [88,  'Costa Rica',           'NA',  7, 11],
        'HP'   => [88,  'Panama',               'NA',  7, 11],
        'H3'   => [88,  'Panama',               'NA',  7, 11],
        'CM'   => [70,  'Cuba',                 'NA',  8, 11],
        'CO'   => [70,  'Cuba',                 'NA',  8, 11],
        'T4'   => [70,  'Cuba',                 'NA',  8, 11],
        'HH'   => [78,  'Haiti',                'NA',  8, 11],
        'HI'   => [72,  'Dominican Republic',   'NA',  8, 11],
        '6Y'   => [82,  'Jamaica',              'NA',  8, 11],
        'ZF'   => [84,  'Cayman Islands',       'NA',  8, 11],
        'VP9'  => [64,  'Bermuda',              'NA',  5,  11],
        'VP5'  => [89,  'Turks & Caicos Is.',   'NA',  8,  11],
        'V3'   => [66,  'Belize',               'NA',  7,  11],
        'V4'   => [249, 'St Kitts & Nevis',     'NA',  8,  11],
        'V2'   => [94,  'Antigua & Barbuda',    'NA',  8,  11],
        'J3'   => [105, 'Grenada',              'NA',  8,  11],
        'J6'   => [97,  'St Lucia',             'NA',  8,  11],
        'J7'   => [95,  'Dominica',             'NA',  8,  11],
        'J8'   => [98,  'St Vincent',           'NA',  8,  11],
        '8P'   => [62,  'Barbados',             'NA',  8,  11],
        'FG'   => [174, 'Guadeloupe',           'NA',  8,  11],
        'FS'   => [213, 'Saint Martin',         'NA',  8,  11],
        'FJ'   => [516, 'Saint Barthelemy',     'NA',  8,  11],
        'FM'   => [175, 'Martinique',           'NA',  8,  11],
        'TO'   => [175, 'Martinique',           'NA',  8,  11],
        'VP2E' => [012, 'Anguilla',             'NA',  8,  11],
        'VP2M' => [96,  'Montserrat',           'NA',  8,  11],
        'VP2V' => [285, 'British Virgin Is.',   'NA',  8,  11],
        'PJ2'  => [517, 'Curacao',              'SA',  9,  11],
        'PJ4'  => [520, 'Bonaire',              'SA',  9,  11],
        'PJ5'  => [518, 'St Eustatius & Saba',  'NA',  8,  11],
        'PJ7'  => [519, 'Sint Maarten',         'NA',  8,  11],
        'P4'   => [91,  'Aruba',                'SA',  9,  11],
        '6J'   => [50,  'Mexico',               'NA',  6,  7],

        // ── South America ──────────────────────────────────────────────────────
        'PY'   => [108, 'Brazil',               'SA', 11, 15],
        'PP'   => [108, 'Brazil',               'SA', 11, 15],
        'PQ'   => [108, 'Brazil',               'SA', 11, 15],
        'PR'   => [108, 'Brazil',               'SA', 11, 15],
        'PS'   => [108, 'Brazil',               'SA', 11, 15],
        'PT'   => [108, 'Brazil',               'SA', 11, 15],
        'PU'   => [108, 'Brazil',               'SA', 11, 15],
        'PV'   => [108, 'Brazil',               'SA', 11, 15],
        'PW'   => [108, 'Brazil',               'SA', 11, 15],
        'PX'   => [108, 'Brazil',               'SA', 11, 15],
        'PY0F' => [56,  'Fernando de Noronha',  'SA', 11, 15],
        'LU'   => [100, 'Argentina',            'SA', 13, 14],
        'LO'   => [100, 'Argentina',            'SA', 13, 14],
        'LP'   => [100, 'Argentina',            'SA', 13, 14],
        'LQ'   => [100, 'Argentina',            'SA', 13, 14],
        'LR'   => [100, 'Argentina',            'SA', 13, 14],
        'LS'   => [100, 'Argentina',            'SA', 13, 14],
        'LT'   => [100, 'Argentina',            'SA', 13, 14],
        'LV'   => [100, 'Argentina',            'SA', 13, 14],
        'LW'   => [100, 'Argentina',            'SA', 13, 14],
        'CE'   => [112, 'Chile',                'SA', 12, 14],
        'CA'   => [112, 'Chile',                'SA', 12, 14],
        'CB'   => [112, 'Chile',                'SA', 12, 14],
        'CC'   => [112, 'Chile',                'SA', 12, 14],
        'CD'   => [112, 'Chile',                'SA', 12, 14],
        'HC'   => [120, 'Ecuador',              'SA', 10, 12],
        'HD'   => [120, 'Ecuador',              'SA', 10, 12],
        'HC8'  => [41,  'Galapagos Islands',    'SA', 10, 12],
        'OA'   => [136, 'Peru',                 'SA', 10, 12],
        'OB'   => [136, 'Peru',                 'SA', 10, 12],
        'CP'   => [104, 'Bolivia',              'SA', 10, 12],
        'ZP'   => [132, 'Paraguay',             'SA', 11, 14],
        'CX'   => [144, 'Uruguay',              'SA', 13, 14],
        'YV'   => [148, 'Venezuela',            'SA',  9, 12],
        'YW'   => [148, 'Venezuela',            'SA',  9, 12],
        'YX'   => [148, 'Venezuela',            'SA',  9, 12],
        'HK'   => [116, 'Colombia',             'SA',  9, 12],
        'HJ'   => [116, 'Colombia',             'SA',  9, 12],
        'PZ'   => [140, 'Suriname',             'SA',  9, 12],
        'FY'   => [129, 'French Guiana',        'SA',  9, 12],
        '8R'   => [129, 'Guyana',               'SA',  9, 12],

        // ── Oceania ────────────────────────────────────────────────────────────
        'VK9X' => [35,  'Christmas Island',     'OC', 29, 54],
        'VK9C' => [38,  'Cocos (Keeling) Is.',  'OC', 29, 54],
        'VK9N' => [189, 'Norfolk Island',       'OC', 32, 60],
        'VK9L' => [147, 'Lord Howe Island',     'OC', 30, 60],
        'VK9W' => [303, 'Willis Island',        'OC', 30, 55],
        'VK9M' => [270, 'Mellish Reef',         'OC', 30, 56],
        'VK0H' => [111, 'Heard Island',         'AF', 38, 68],
        'VK0M' => [153, 'Macquarie Island',     'OC', 60, 60],
        'VK'   => [150, 'Australia',            'OC', 29, 55],
        'ZL7'  => [34,  'Chatham Islands',      'OC', 32, 60],
        'ZL8'  => [133, 'Kermadec Islands',     'OC', 32, 60],
        'ZL9'  => [16,  'Auckland & Campbell',  'OC', 32, 60],
        'ZL'   => [170, 'New Zealand',          'OC', 32, 60],
        'ZK3'  => [301, 'Tokelau Islands',      'OC', 31, 62],
        'A3'   => [160, 'Tonga',                'OC', 32, 62],
        '5W'   => [277, 'Samoa',                'OC', 32, 62],
        'KH8S' => [9,   'Swains Island',        'OC', 32, 62],
        'WH8'  => [9,   'American Samoa',       'OC', 32, 62],
        'E5'   => [234, 'Cook Islands',         'OC', 32, 62],
        'ZK1'  => [234, 'Cook Islands',         'OC', 32, 62],
        'E6'   => [175, 'Niue',                 'OC', 32, 62],
        'FO'   => [175, 'French Polynesia',     'OC', 31, 63],
        'FK'   => [162, 'New Caledonia',        'OC', 28, 56],
        'FW'   => [298, 'Wallis & Futuna Is.',  'OC', 32, 62],
        'YJ'   => [158, 'Vanuatu',              'OC', 28, 56],
        'H4'   => [185, 'Solomon Islands',      'OC', 28, 51],
        'H40'  => [185, 'Temotu Province',      'OC', 28, 51],
        'T2'   => [282, 'Tuvalu',               'OC', 31, 65],
        'T30'  => [301, 'W. Kiribati',          'OC', 31, 65],
        'T31'  => [31,  'C. Kiribati',          'OC', 31, 61],
        'T32'  => [233, 'E. Kiribati',          'OC', 31, 61],
        'T33'  => [490, 'Banaba Island',        'OC', 31, 65],
        'T8'   => [22,  'Palau',                'OC', 27, 64],
        'KC6'  => [22,  'Palau',                'OC', 27, 64],
        'V6'   => [173, 'Micronesia',           'OC', 27, 64],
        'V7'   => [168, 'Marshall Islands',     'OC', 31, 65],
        'C2'   => [157, 'Nauru',                'OC', 31, 65],
        'P2'   => [163, 'Papua New Guinea',     'OC', 28, 51],
        '9M0'  => [381, 'Spratly Islands',      'AS', 26, 50],

        // ── Africa ─────────────────────────────────────────────────────────────
        'ZS'   => [462, 'South Africa',         'AF', 38, 57],
        'ZR'   => [462, 'South Africa',         'AF', 38, 57],
        'ZT'   => [462, 'South Africa',         'AF', 38, 57],
        'ZU'   => [462, 'South Africa',         'AF', 38, 57],
        'ZV'   => [462, 'South Africa',         'AF', 38, 57],
        'ZW'   => [462, 'South Africa',         'AF', 38, 57],
        '3DA'  => [468, 'Eswatini',             'AF', 38, 57],
        '3D2'  => [176, 'Fiji',                 'OC', 28, 56],
        '7P'   => [432, 'Lesotho',              'AF', 38, 57],
        'Z2'   => [452, 'Zimbabwe',             'AF', 38, 53],
        '9J'   => [482, 'Zambia',               'AF', 37, 53],
        'Z8'   => [521, 'South Sudan',          'AF', 34, 48],
        'ST'   => [466, 'Sudan',                'AF', 34, 48],
        '7O'   => [492, 'Yemen',                'AS', 21, 39],
        '5Z'   => [430, 'Kenya',                'AF', 37, 48],
        'J2'   => [382, 'Djibouti',             'AF', 37, 48],
        'E3'   => [51,  'Eritrea',              'AF', 34, 48],
        'ET'   => [420, 'Ethiopia',             'AF', 37, 48],
        '5A'   => [436, 'Libya',                'AF', 33, 38],
        'SU'   => [478, 'Egypt',                'AF', 34, 38],
        'CN'   => [444, 'Morocco',              'AF', 33, 37],
        '7T'   => [400, 'Algeria',              'AF', 33, 37],
        '7U'   => [400, 'Algeria',              'AF', 33, 37],
        '7V'   => [400, 'Algeria',              'AF', 33, 37],
        '7W'   => [400, 'Algeria',              'AF', 33, 37],
        '7X'   => [400, 'Algeria',              'AF', 33, 37],
        '7Y'   => [400, 'Algeria',              'AF', 33, 37],
        '3V'   => [474, 'Tunisia',              'AF', 33, 37],
        'TS'   => [474, 'Tunisia',              'AF', 33, 37],
        'EA9'  => [32,  'Ceuta & Melilla',      'AF', 14, 37],
        'D4'   => [409, 'Cape Verde',           'AF', 35, 46],
        'S9'   => [219, 'Sao Tome & Principe',  'AF', 36, 52],
        'TJ'   => [406, 'Cameroon',             'AF', 36, 47],
        'TL'   => [408, 'Central African Rep.', 'AF', 36, 47],
        'TN'   => [412, 'Republic of Congo',    'AF', 36, 52],
        'TR'   => [420, 'Gabon',                'AF', 36, 52],
        'TT'   => [404, 'Chad',                 'AF', 34, 47],
        'TU'   => [428, 'Ivory Coast',          'AF', 35, 46],
        'TY'   => [416, 'Benin',                'AF', 35, 46],
        'TZ'   => [442, 'Mali',                 'AF', 35, 46],
        '5T'   => [444, 'Mauritania',           'AF', 35, 46],
        '5U'   => [440, 'Niger',                'AF', 35, 46],
        '5V'   => [483, 'Togo',                 'AF', 35, 46],
        '5N'   => [450, 'Nigeria',              'AF', 35, 46],
        'D2'   => [401, 'Angola',               'AF', 36, 52],
        'D3'   => [401, 'Angola',               'AF', 36, 52],
        '3C'   => [414, 'Equatorial Guinea',    'AF', 36, 52],
        '9G'   => [424, 'Ghana',                'AF', 35, 46],
        '9L'   => [458, 'Sierra Leone',         'AF', 35, 46],
        '9O'   => [414, 'DR Congo',             'AF', 36, 52],
        '9Q'   => [414, 'DR Congo',             'AF', 36, 52],
        'EL'   => [434, 'Liberia',              'AF', 35, 46],
        '3X'   => [107, 'Guinea',               'AF', 35, 46],
        'J5'   => [109, 'Guinea-Bissau',        'AF', 35, 46],
        '6W'   => [456, 'Senegal',              'AF', 35, 46],
        'C5'   => [35,  'The Gambia',           'AF', 35, 46],
        '9U'   => [404, 'Burundi',              'AF', 36, 53],
        '9X'   => [454, 'Rwanda',               'AF', 36, 53],
        '5H'   => [470, 'Tanzania',             'AF', 37, 53],
        '5X'   => [190, 'Uganda',               'AF', 36, 48],
        'A2'   => [7,   'Botswana',             'AF', 38, 57],
        '7Q'   => [108, 'Malawi',               'AF', 37, 53],
        'C8'   => [181, 'Mozambique',           'AF', 37, 53],
        'C9'   => [181, 'Mozambique',           'AF', 37, 53],
        'V5'   => [464, 'Namibia',              'AF', 38, 57],
        'V9'   => [416, 'Zimbabwe',             'AF', 38, 53],
        'XT'   => [480, 'Burkina Faso',         'AF', 35, 46],
        'S0'   => [376, 'Western Sahara',       'AF', 33, 46],
        'E4'   => [510, 'Palestine',            'AS', 20, 39],
        'SU'   => [478, 'Egypt',                'AF', 34, 38],
        'ZD7'  => [250, 'St Helena',            'AF', 36, 66],
        'ZD8'  => [205, 'Ascension Island',     'AF', 36, 66],
        'ZD9'  => [274, 'Tristan da Cunha',     'AF', 38, 66],
        '5B'   => [215, 'Cyprus',               'AS', 20, 39],
        '9H'   => [257, 'Malta',                'EU', 15, 28],
        'VQ9'  => [30,  'Chagos Is./BIOT',     'AF', 39, 41],
        '3B8'  => [165, 'Mauritius',            'AF', 39, 53],
        '3B9'  => [207, 'Rodriguez Island',     'AF', 39, 53],
        'FH'   => [169, 'Mayotte',              'AF', 39, 53],
        'FR'   => [183, 'Reunion Island',       'AF', 39, 53],
        'S7'   => [379, 'Seychelles',           'AF', 39, 53],
        'FT5W' => [440, 'Crozet Island',        'AF', 38, 68],
        'FT5X' => [131, 'Kerguelen Islands',    'AF', 38, 68],
        'FT5Z' => [440, 'Glorioso Islands',     'AF', 39, 53],
        '5R'   => [169, 'Madagascar',           'AF', 39, 53],
        '6Y'   => [82,  'Jamaica',              'NA',  8, 11],
        'FP'   => [277, 'St Pierre & Miquelon', 'NA',  5,  9],
        'CY0'  => [211, 'Sable Island',         'NA',  5,  9],
        'CY9'  => [252, 'St Paul Island',       'NA',  5,  9],
        'ZS8'  => [258, 'Prince Edward & Marion','AF', 38, 57],

        // ── Misc / ITU ─────────────────────────────────────────────────────────
        '4U1U' => [529, 'ITU HQ (Geneva)',      'EU', 14, 28],
        '4U1V' => [236, 'IARC (Vienna)',        'EU', 15, 28],
        'HV'   => [295, 'Vatican City',         'EU', 15, 28],
        'C91'  => [181, 'Mozambique',           'AF', 37, 53],
        'FP'   => [277, 'St Pierre & Miquelon', 'NA',  5,  9],
        'VP6'  => [172, 'Pitcairn Island',      'OC', 32, 63],
        'VP8'  => [141, 'Falkland Islands',     'SA', 13, 16],
        'D6'   => [411, 'Comoro Islands',       'AF', 39, 53],
    ];

    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Look up DXCC data for a callsign.
     * Tries Club Log API first; falls back to the bundled static table.
     *
     * @return array{dxcc:int,country:string,cont:string,cqz:int,ituz:int}|null
     */
    public function lookup(string $callsign): ?array
    {
        $lookupCall = strtoupper(preg_replace('/\/[A-Z0-9]{1,3}$/', '', trim($callsign)));

        if ($lookupCall === '') {
            return null;
        }

        $key = 'dxcc_v1_' . $lookupCall;

        return Cache::remember($key, self::CACHE_TTL, function () use ($lookupCall) {
            // 1. Try Club Log API
            $online = $this->lookupOnline($lookupCall);
            if ($online !== null) {
                return $online;
            }

            // 2. Fall back to bundled static table
            return $this->lookupStatic($lookupCall);
        });
    }

    /**
     * Like lookup() but always discards any cached result first, forcing a
     * fresh Club Log API call (with static-table fallback).  Use this during
     * explicit enrichment runs so stale / wrong cached values are never
     * written back to the database.
     */
    private function lookupFresh(string $callsign): ?array
    {
        $lookupCall = strtoupper(preg_replace('/\/[A-Z0-9]{1,3}$/', '', trim($callsign)));

        if ($lookupCall !== '') {
            Cache::forget('dxcc_v1_' . $lookupCall);
        }

        return $this->lookup($callsign);
    }

    private function lookupOnline(string $callsign): ?array
    {
        try {
            $resp = Http::timeout(self::TIMEOUT)
                ->get(sprintf(self::API_URL, urlencode($callsign)));

            if (! $resp->successful()) {
                return null;
            }

            $data = $resp->json();

            if (empty($data['DXCC']) || (int) $data['DXCC'] === 0) {
                return null;
            }

            return [
                'dxcc'    => (int) $data['DXCC'],
                'country' => isset($data['Name'])     ? ucwords(strtolower($data['Name'])) : null,
                'cont'    => $data['Continent']       ?? null,
                'cqz'     => isset($data['CQZ'])      ? (int) $data['CQZ']  : null,
                'ituz'    => isset($data['ITUZ'])      ? (int) $data['ITUZ'] : null,
            ];
        } catch (\Throwable $e) {
            Log::debug('DxccLookupService: Club Log unreachable (' . $e->getMessage() . '), using static table.');
            return null;
        }
    }

    private function lookupStatic(string $callsign): ?array
    {
        // Try prefix from longest to shortest (max 5 chars covers all cases)
        $maxLen = min(strlen($callsign), 5);
        for ($len = $maxLen; $len >= 1; $len--) {
            $prefix = substr($callsign, 0, $len);
            if (isset(self::PREFIXES[$prefix])) {
                [$dxcc, $country, $cont, $cqz, $ituz] = self::PREFIXES[$prefix];
                return compact('dxcc', 'country', 'cont', 'cqz', 'ituz');
            }
        }

        return null;
    }

    /**
     * Enrich all QSOs for a profile, overwriting every DXCC-related field with
     * a fresh lookup result.  The cache is bypassed for every callsign so
     * stale or wrong previously-cached values cannot be written back.
     *
     * @return array{enriched:int,remaining:int}
     */
    public function enrichProfile(int $profileId): array
    {
        $qsos = Qso::whereHas('log', fn($q) => $q->where('profile_id', $profileId))
            ->select(['id', 'call'])
            ->get();

        if ($qsos->isEmpty()) {
            return ['enriched' => 0, 'remaining' => 0];
        }

        $byCall  = $qsos->groupBy('call');
        $updates = [];

        foreach ($byCall as $call => $group) {
            // lookupFresh() clears any cached result first so wrong values
            // (e.g. DXCC 205 imported from an ADIF file) are always replaced.
            $data = $this->lookupFresh($call);
            if ($data) {
                foreach ($group as $qso) {
                    $updates[$qso->id] = $data;
                }
            }
        }

        foreach ($updates as $id => $data) {
            Qso::where('id', $id)->update(array_filter([
                'dxcc'    => $data['dxcc']    ?? null,
                'country' => $data['country'] ?? null,
                'cont'    => $data['cont']    ?? null,
                'cqz'     => $data['cqz']     ?? null,
                'ituz'    => $data['ituz']    ?? null,
            ], fn($v) => $v !== null));
        }

        $remaining = Qso::whereHas('log', fn($q) => $q->where('profile_id', $profileId))
            ->whereNull('dxcc')
            ->count();

        return [
            'enriched'  => count($updates),
            'remaining' => $remaining,
        ];
    }

    public function missingCount(int $profileId): int
    {
        return Qso::whereHas('log', fn($q) => $q->where('profile_id', $profileId))
            ->whereNull('dxcc')
            ->count();
    }

    /**
     * Enrich up to $limit SWL entries with missing DXCC data for a given profile.
     * SWL callsigns like HB9-1134 are matched via prefix table (HB → Switzerland).
     *
     * @return array{enriched:int,remaining:int}
     */
    public function enrichSwlEntries(int $profileId, int $limit = 50): array
    {
        $entries = SwlEntry::whereHas('qso.log', fn($q) => $q->where('profile_id', $profileId))
            ->whereNull('swl_dxcc')
            ->select(['id', 'swl_call'])
            ->limit($limit)
            ->get();

        if ($entries->isEmpty()) {
            return ['enriched' => 0, 'remaining' => 0];
        }

        $byCall  = $entries->groupBy('swl_call');
        $updates = [];

        foreach ($byCall as $call => $group) {
            $data = $this->lookup($call);
            if ($data) {
                foreach ($group as $entry) {
                    $updates[$entry->id] = $data;
                }
            }
        }

        foreach ($updates as $id => $data) {
            SwlEntry::where('id', $id)->update(array_filter([
                'swl_dxcc'    => $data['dxcc']    ?? null,
                'swl_country' => $data['country'] ?? null,
            ], fn($v) => $v !== null));
        }

        $remaining = SwlEntry::whereHas('qso.log', fn($q) => $q->where('profile_id', $profileId))
            ->whereNull('swl_dxcc')
            ->count();

        return [
            'enriched'  => count($updates),
            'remaining' => $remaining,
        ];
    }

    public function missingSwlCount(int $profileId): int
    {
        return SwlEntry::whereHas('qso.log', fn($q) => $q->where('profile_id', $profileId))
            ->whereNull('swl_dxcc')
            ->count();
    }
}

<?php

namespace App\Helpers;

/**
 * Maps DXCC entity numbers to ISO 3166-1 alpha-2 country codes
 * and generates Unicode flag emoji (no CDN or image files required).
 */
class DxccHelper
{
    // DXCC entity number → ISO 3166-1 alpha-2
    private const ISO = [
        // ── Europe ────────────────────────────────────────────────────────────
        259 => 'LI', // Liechtenstein
        287 => 'CH', // Switzerland
        230 => 'DE', // Germany
        206 => 'AT', // Austria
        227 => 'FR', // France
        248 => 'IT', // Italy
        263 => 'NL', // Netherlands
        209 => 'BE', // Belgium
        254 => 'LU', // Luxembourg
        221 => 'DK', // Denmark
        284 => 'SE', // Sweden
        224 => 'FI', // Finland
        266 => 'NO', // Norway
        242 => 'IS', // Iceland
        281 => 'ES', // Spain
        32  => 'ES', // Ceuta & Melilla
        272 => 'PT', // Portugal
        223 => 'GB', // England
        294 => 'GB', // Wales
        279 => 'GB', // Scotland
        265 => 'GB', // Northern Ireland
        213 => 'IM', // Isle of Man
        106 => 'GG', // Guernsey / Jersey
        245 => 'IE', // Ireland
        295 => 'VA', // Vatican City
        278 => 'SM', // San Marino
        260 => 'MC', // Monaco
        203 => 'AD', // Andorra
        239 => 'HU', // Hungary
        503 => 'CZ', // Czech Republic
        504 => 'SK', // Slovak Republic
        275 => 'RO', // Romania
        269 => 'PL', // Poland
        296 => 'RS', // Serbia
        497 => 'HR', // Croatia
        499 => 'SI', // Slovenia
        501 => 'BA', // Bosnia-Herzegovina
        502 => 'MK', // North Macedonia
        514 => 'ME', // Montenegro
        522 => 'XK', // Kosovo
        146 => 'LT', // Lithuania
        145 => 'LV', // Latvia
        52  => 'EE', // Estonia
        212 => 'BG', // Bulgaria
        236 => 'GR', // Greece
        40  => 'GR', // Crete
        45  => 'GR', // Dodecanese
        7   => 'AL', // Albania
        233 => 'GI', // Gibraltar
        257 => 'MT', // Malta
        215 => 'CY', // Cyprus
        // Russia / Former Soviet
        54  => 'RU', // European Russia
        15  => 'RU', // Asiatic Russia
        21  => 'AZ', // Azerbaijan
        292 => 'UZ', // Uzbekistan
        130 => 'KZ', // Kazakhstan
        14  => 'AM', // Armenia
        75  => 'GE', // Georgia
        262 => 'TJ', // Tajikistan
        280 => 'TM', // Turkmenistan
        135 => 'KG', // Kyrgyzstan
        288 => 'UA', // Ukraine
        27  => 'BY', // Belarus
        179 => 'MD', // Moldova
        // ── Middle East ───────────────────────────────────────────────────────
        390 => 'TR', // Turkey
        388 => 'SY', // Syria
        354 => 'LB', // Lebanon
        348 => 'JO', // Jordan
        336 => 'IL', // Israel / Palestine
        510 => 'PS', // Palestine
        370 => 'OM', // Oman
        391 => 'AE', // UAE
        376 => 'QA', // Qatar
        304 => 'BH', // Bahrain
        378 => 'SA', // Saudi Arabia
        348 => 'KW', // Kuwait — Note: Jordan also 348; KW takes priority here
        333 => 'IQ', // Iraq
        492 => 'YE', // Yemen
        // ── Asia ──────────────────────────────────────────────────────────────
        138 => 'PK', // Pakistan
        324 => 'IN', // India
        330 => 'IR', // Iran
        339 => 'JP', // Japan
        137 => 'KR', // South Korea
        344 => 'KP', // North Korea
        318 => 'CN', // China
        386 => 'TW', // Taiwan
        321 => 'HK', // Hong Kong
        152 => 'MO', // Macao
        363 => 'MN', // Mongolia
        387 => 'TH', // Thailand
        293 => 'VN', // Vietnam
        143 => 'LA', // Laos
        312 => 'KH', // Cambodia
        309 => 'MM', // Myanmar
        381 => 'SG', // Singapore
        299 => 'MY', // West Malaysia
        46  => 'MY', // East Malaysia/Sabah
        375 => 'PH', // Philippines
        327 => 'ID', // Indonesia
        345 => 'BN', // Brunei
        369 => 'NP', // Nepal
        310 => 'BD', // Bangladesh
        315 => 'LK', // Sri Lanka
        306 => 'BT', // Bhutan
        // ── Oceania ───────────────────────────────────────────────────────────
        150 => 'AU', // Australia
        170 => 'NZ', // New Zealand
        175 => 'PF', // French Polynesia
        162 => 'NC', // New Caledonia
        158 => 'VU', // Vanuatu
        185 => 'SB', // Solomon Islands
        163 => 'PG', // Papua New Guinea
        277 => 'WS', // Samoa
        160 => 'TO', // Tonga
        282 => 'TV', // Tuvalu
        157 => 'NR', // Nauru
        176 => 'FJ', // Fiji
        173 => 'FM', // Micronesia
        168 => 'MH', // Marshall Islands
        // ── North America ─────────────────────────────────────────────────────
        291 => 'US', // United States
        1   => 'CA', // Canada
        6   => 'US', // Alaska
        50  => 'MX', // Mexico
        82  => 'JM', // Jamaica
        70  => 'CU', // Cuba
        72  => 'DO', // Dominican Republic
        81  => 'HT', // Haiti
        86  => 'NI', // Nicaragua
        308 => 'CR', // Costa Rica
        88  => 'PA', // Panama
        76  => 'GT', // Guatemala
        202 => 'PR', // Puerto Rico
        285 => 'VI', // Virgin Islands
        // ── South America ─────────────────────────────────────────────────────
        108 => 'BR', // Brazil
        100 => 'AR', // Argentina
        112 => 'CL', // Chile
        136 => 'PE', // Peru
        104 => 'BO', // Bolivia
        144 => 'UY', // Uruguay
        148 => 'VE', // Venezuela
        116 => 'CO', // Colombia
        120 => 'EC', // Ecuador
        140 => 'SR', // Suriname
        129 => 'GF', // French Guiana
        // ── Africa ────────────────────────────────────────────────────────────
        462 => 'ZA', // South Africa
        430 => 'KE', // Kenya
        420 => 'ET', // Ethiopia
        478 => 'EG', // Egypt
        444 => 'MA', // Morocco
        400 => 'DZ', // Algeria
        474 => 'TN', // Tunisia
        466 => 'SD', // Sudan
        521 => 'SS', // South Sudan
        482 => 'ZM', // Zambia
        452 => 'ZW', // Zimbabwe
        432 => 'LS', // Lesotho
        468 => 'SZ', // Eswatini
        181 => 'MZ', // Mozambique
        169 => 'MG', // Madagascar
        411 => 'KM', // Comoro Islands
        165 => 'MU', // Mauritius
        379 => 'SC', // Seychelles
    ];

    // DXCC entity number → human-readable country name (fallback when DB country field is empty)
    private const NAMES = [
        259 => 'Liechtenstein',       287 => 'Switzerland',        230 => 'Germany',
        206 => 'Austria',             227 => 'France',             248 => 'Italy',
        263 => 'Netherlands',         209 => 'Belgium',            254 => 'Luxembourg',
        221 => 'Denmark',             284 => 'Sweden',             224 => 'Finland',
        266 => 'Norway',              242 => 'Iceland',            281 => 'Spain',
        32  => 'Ceuta & Melilla',     272 => 'Portugal',           223 => 'England',
        294 => 'Wales',               279 => 'Scotland',           265 => 'N. Ireland',
        213 => 'Isle of Man',         106 => 'Guernsey',           245 => 'Ireland',
        295 => 'Vatican City',        278 => 'San Marino',         260 => 'Monaco',
        203 => 'Andorra',             239 => 'Hungary',            503 => 'Czech Republic',
        504 => 'Slovakia',            275 => 'Romania',            269 => 'Poland',
        296 => 'Serbia',              497 => 'Croatia',            499 => 'Slovenia',
        501 => 'Bosnia-Herz.',        502 => 'N. Macedonia',       514 => 'Montenegro',
        522 => 'Kosovo',              146 => 'Lithuania',          145 => 'Latvia',
        52  => 'Estonia',             212 => 'Bulgaria',           236 => 'Greece',
        40  => 'Crete',               45  => 'Dodecanese',         7   => 'Albania',
        233 => 'Gibraltar',           257 => 'Malta',              215 => 'Cyprus',
        54  => 'Russia (EU)',         15  => 'Russia (AS)',        21  => 'Azerbaijan',
        292 => 'Uzbekistan',          130 => 'Kazakhstan',         14  => 'Armenia',
        75  => 'Georgia',             262 => 'Tajikistan',         280 => 'Turkmenistan',
        135 => 'Kyrgyzstan',          288 => 'Ukraine',            27  => 'Belarus',
        179 => 'Moldova',             390 => 'Turkey',             388 => 'Syria',
        354 => 'Lebanon',             348 => 'Jordan',             336 => 'Israel',
        510 => 'Palestine',           370 => 'Oman',               391 => 'UAE',
        376 => 'Qatar',               304 => 'Bahrain',            378 => 'Saudi Arabia',
        333 => 'Iraq',                492 => 'Yemen',              138 => 'Pakistan',
        324 => 'India',               330 => 'Iran',               339 => 'Japan',
        137 => 'South Korea',         344 => 'North Korea',        318 => 'China',
        386 => 'Taiwan',              321 => 'Hong Kong',          152 => 'Macao',
        363 => 'Mongolia',            387 => 'Thailand',           293 => 'Vietnam',
        143 => 'Laos',                312 => 'Cambodia',           309 => 'Myanmar',
        381 => 'Singapore',           299 => 'West Malaysia',      46  => 'East Malaysia',
        375 => 'Philippines',         327 => 'Indonesia',          345 => 'Brunei',
        369 => 'Nepal',               310 => 'Bangladesh',         315 => 'Sri Lanka',
        306 => 'Bhutan',              150 => 'Australia',          170 => 'New Zealand',
        175 => 'French Polynesia',    162 => 'New Caledonia',      158 => 'Vanuatu',
        185 => 'Solomon Islands',     163 => 'Papua New Guinea',   277 => 'Samoa',
        160 => 'Tonga',               282 => 'Tuvalu',             157 => 'Nauru',
        176 => 'Fiji',                173 => 'Micronesia',         168 => 'Marshall Islands',
        291 => 'United States',       1   => 'Canada',             6   => 'Alaska',
        50  => 'Mexico',              82  => 'Jamaica',            70  => 'Cuba',
        72  => 'Dominican Rep.',      81  => 'Haiti',              86  => 'Nicaragua',
        308 => 'Costa Rica',          88  => 'Panama',             76  => 'Guatemala',
        202 => 'Puerto Rico',         285 => 'Virgin Islands',     108 => 'Brazil',
        100 => 'Argentina',           112 => 'Chile',              136 => 'Peru',
        104 => 'Bolivia',             144 => 'Uruguay',            148 => 'Venezuela',
        116 => 'Colombia',            120 => 'Ecuador',            140 => 'Suriname',
        129 => 'French Guiana',       462 => 'South Africa',       430 => 'Kenya',
        420 => 'Ethiopia',            478 => 'Egypt',              444 => 'Morocco',
        400 => 'Algeria',             474 => 'Tunisia',            466 => 'Sudan',
        521 => 'South Sudan',         482 => 'Zambia',             452 => 'Zimbabwe',
        432 => 'Lesotho',             468 => 'Eswatini',           181 => 'Mozambique',
        169 => 'Madagascar',          411 => 'Comoro Islands',     165 => 'Mauritius',
        379 => 'Seychelles',
    ];

    /**
     * Returns all DXCC entities as [{dxcc, name}] sorted by name, for use in JS autocomplete.
     */
    public static function allEntities(): array
    {
        $entities = [];
        foreach (self::NAMES as $dxcc => $name) {
            $entities[] = ['dxcc' => $dxcc, 'name' => $name];
        }
        usort($entities, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $entities;
    }

    /**
     * Returns a country name for a DXCC entity number, or null if unknown.
     * Use as fallback when the QSO country field is empty.
     */
    public static function countryName(?int $dxcc): ?string
    {
        if ($dxcc === null) {
            return null;
        }
        return self::NAMES[$dxcc] ?? null;
    }

    /**
     * Returns ISO 3166-1 alpha-2 code for a DXCC entity number, or null if unknown.
     */
    public static function isoCode(?int $dxcc): ?string
    {
        if ($dxcc === null) {
            return null;
        }
        return self::ISO[$dxcc] ?? null;
    }

    /**
     * Returns a Unicode flag emoji for a DXCC entity number.
     * Returns empty string if the DXCC is unknown.
     */
    public static function flagEmoji(?int $dxcc): string
    {
        $iso = self::isoCode($dxcc);
        if ($iso === null || strlen($iso) !== 2) {
            return '';
        }
        $iso = strtoupper($iso);
        return mb_chr(0x1F1E6 + ord($iso[0]) - 65) . mb_chr(0x1F1E6 + ord($iso[1]) - 65);
    }
}

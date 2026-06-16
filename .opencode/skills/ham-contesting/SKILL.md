---
name: ham-contesting
description: Amateur radio contesting concepts, contest rules, exchange formats, scoring, Cabrillo log format, contest database design, and Laravel implementation for contest logging and management
---

## What I do

- Model contest rules, exchanges, scoring, and multiplier logic in Laravel
- Design database schemas for contest logging and results
- Parse and generate Cabrillo log files
- Implement real-time scoring, rate calculations, and dupe checking
- Build contest-specific exchange validation
- Track band/mode multipliers and QSO points

## Core contest concepts

### Exchange types
| Type | Example contests | Sent/Received |
|------|-----------------|---------------|
| RST + Zone | CQ WW DX (SSB/CW) | 59 14 / 59 25 |
| RST + Serial | CQ WPX, WAE | 59 001 / 59 042 |
| RST + State/Province | ARRL DX | 59 CA / 59 100W |
| Class + Section | ARRL Field Day | 2A SNJ |
| RST + DOK | DARC 10M | 59 H03 |
| RST + Age | All Asian DX | 59 35 |
| Serial + Precedence + Check + Section | Sweepstakes | 123 A 78 SNJ |
| Callsign only | VHF contests | - |
| Grid square | VHF/UHF contests | FN20 |

### Scoring patterns
| Contest | QSO points | Multipliers |
|---------|-----------|-------------|
| CQ WW DX | 1 (same cont), 2 (diff cont), 3 (diff cont + DX) | CQ zones × DXCC per band |
| CQ WPX | 1-3 depending on band + continent | Unique prefixes per band |
| ARRL DX | 3 per QSO | DXCC entities (DX) or states (W/VE) per band |
| WAE | 1 per QSO + QTCs | DXCC per band |
| IARU HF | 1 (same zone), 3 (same cont), 5 (diff cont) | ITU zones + HQ stations per band |

### Common multiplier types
- **DXCC entities** per band (CQ WW, ARRL DX)
- **CQ zones** per band (CQ WW)
- **ITU zones** per band (IARU)
- **Prefixes** per band (CQ WPX)
- **States/Provinces** per band
- **Grid squares** per band (VHF)
- **DOK** per band (DARC)

## Cabrillo format (v3.0)

```
START-OF-LOG: 3.0
CALLSIGN: HB9VC
CONTEST: CQ-WW-SSB
CATEGORY-ASSISTED: NON-ASSISTED
CATEGORY-BAND: ALL
CATEGORY-MODE: SSB
CATEGORY-OPERATOR: SINGLE-OP
CATEGORY-POWER: HIGH
CATEGORY-STATION: FIXED
CATEGORY-TRANSMITTER: ONE
CLAIMED-SCORE: 1234567
CLUB:
OPERATORS: HB9VC
NAME: Chris
ADDRESS: ...
SOAPBOX: Great conditions on 20m
QSO: 14200 PH 2024-01-27 1423 HB9VC         59  14    DL1ABC        59  14
QSO: 14200 PH 2024-01-27 1425 HB9VC         59  14    F5XYZ         59  14
QSO:  7050 PH 2024-01-27 1430 HB9VC         59  14    SP1ABC        59  15
END-OF-LOG:
```

### Cabrillo QSO line format
```
QSO: FREQ MODE DATE      TIME MYCALL        EXCH         THEIRCALL     EXCH
QSO: ^^^^^ ^^ ^^^^^^^^^^ ^^^^ ^^^^^^^^^^^^^ ^^^^^^^^^^^^ ^^^^^^^^^^^^^ ^^^^^^^^^^^^
     5     2  10         4    13            variable     13            variable
```
Columns are space-padded to fixed widths.

## Database design

### Contest definition
```php
Schema::create('contests', function (Blueprint $table) {
    $table->id();
    $table->string('contest_id', 50)->unique();  // ADIF CONTEST_ID
    $table->string('name');
    $table->string('sponsor')->nullable();
    $table->enum('mode', ['SSB', 'CW', 'RTTY', 'FT8', 'MIXED']);
    $table->json('bands');                        // Allowed bands
    $table->json('exchange_fields_sent');          // ['rst', 'zone']
    $table->json('exchange_fields_rcvd');
    $table->json('scoring_rules');                // Point calculation rules
    $table->json('multiplier_rules');             // Multiplier types per band
    $table->timestamps();
});
```

### Contest entry (an operator's participation)
```php
Schema::create('contest_entries', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained();
    $table->foreignId('contest_id')->constrained();
    $table->year('year');
    $table->string('category_operator');   // SINGLE-OP, MULTI-SINGLE, etc.
    $table->string('category_band');       // ALL, 20M, etc.
    $table->string('category_mode');
    $table->string('category_power');      // HIGH, LOW, QRP
    $table->unsignedInteger('claimed_score')->default(0);
    $table->timestamps();
    $table->unique(['user_id', 'contest_id', 'year']);
});
```

### Contest QSO
```php
Schema::create('contest_qsos', function (Blueprint $table) {
    $table->id();
    $table->foreignId('contest_entry_id')->constrained()->cascadeOnDelete();
    $table->foreignId('qso_id')->nullable()->constrained();
    $table->string('callsign', 20);
    $table->dateTime('qso_datetime');
    $table->string('band', 10);
    $table->string('mode', 10);
    $table->decimal('freq', 12, 6)->nullable();
    $table->string('exchange_sent', 50);
    $table->string('exchange_rcvd', 50);
    $table->unsignedSmallInteger('qso_points')->default(0);
    $table->boolean('is_multiplier')->default(false);
    $table->boolean('is_dupe')->default(false);
    $table->json('multiplier_values')->nullable();
    $table->timestamps();

    $table->index(['contest_entry_id', 'callsign', 'band']);
    $table->index(['contest_entry_id', 'qso_datetime']);
});
```

## Dupe checking logic

```php
public function isDupe(ContestEntry $entry, string $callsign, string $band, string $mode): bool
{
    $query = $entry->contestQsos()
        ->where('callsign', strtoupper($callsign))
        ->where('is_dupe', false);

    // Most contests: dupe = same call on same band (regardless of mode)
    // Some contests: dupe = same call on same band AND mode
    if ($entry->contest->dupe_check_includes_mode) {
        $query->where('mode', $mode);
    }

    $query->where('band', $band);

    return $query->exists();
}
```

## Rate calculation

```php
public function calculateRate(ContestEntry $entry, Carbon $at, int $minutes = 60): float
{
    $count = $entry->contestQsos()
        ->where('is_dupe', false)
        ->where('qso_datetime', '>=', $at->copy()->subMinutes($minutes))
        ->where('qso_datetime', '<=', $at)
        ->count();

    return ($count / $minutes) * 60; // QSOs per hour
}
```

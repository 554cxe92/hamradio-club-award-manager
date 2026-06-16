---
name: ham-special-callsign
description: Amateur radio special callsign activation management including event callsigns, commemorative activations, operator scheduling, activation periods, QSO tracking, and certificate generation in Laravel
---

## What I do

- Design database schemas for special callsign activations and events
- Track activation periods, operator schedules, and band/mode coverage
- Manage multiple operators sharing one special callsign
- Generate activation statistics and certificate data
- Handle QSO logging under special callsigns with operator attribution
- Build public activation pages and real-time dashboards

## Concepts

### Types of special callsigns
- **Commemorative**: One-time events (anniversaries, national days) — e.g. HB100VC, HE8VC
- **Contest specials**: Contest-specific callsigns — e.g. HB9VC used in CQWW
- **Award activations**: Activating references for award programs (SOTA, POTA, WWFF, castles, lighthouses)
- **Club activations**: Club callsigns with rotating operators
- **DXpeditions**: Rare entity activations — e.g. 3B7A

### Activation lifecycle
1. **Planning**: Define callsign, dates, operators, target bands/modes
2. **License/permit**: Obtain special callsign permit (country-specific)
3. **Activation**: Operators log QSOs during the activation period
4. **Post-processing**: Merge logs, dedupe, upload to LoTW/eQSL/ClubLog
5. **Certificates/awards**: Generate and distribute certificates to contacts

## Database design

### Activation
```php
Schema::create('activations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained();          // Organizer
    $table->string('callsign', 20);                       // Special callsign
    $table->string('title');                               // "50 Years Radio Club Zurich"
    $table->text('description')->nullable();
    $table->string('type');                                // commemorative, award, dxpedition, club
    $table->date('start_date');
    $table->date('end_date');
    $table->string('reference')->nullable();               // SOTA ref, castle ref, etc.
    $table->string('reference_type')->nullable();          // SOTA, POTA, WWFF, COTA, etc.
    $table->string('gridsquare', 8)->nullable();
    $table->unsignedSmallInteger('dxcc')->nullable();
    $table->string('country')->nullable();
    $table->boolean('is_public')->default(true);
    $table->boolean('certificate_enabled')->default(false);
    $table->string('certificate_template')->nullable();
    $table->string('website_url')->nullable();
    $table->string('qsl_info')->nullable();
    $table->timestamps();

    $table->index(['callsign', 'start_date', 'end_date']);
});
```

### Activation operators
```php
Schema::create('activation_operators', function (Blueprint $table) {
    $table->id();
    $table->foreignId('activation_id')->constrained()->cascadeOnDelete();
    $table->foreignId('user_id')->nullable()->constrained();
    $table->string('operator_callsign', 20);
    $table->enum('role', ['organizer', 'operator', 'logger']);
    $table->timestamps();

    $table->unique(['activation_id', 'operator_callsign']);
});
```

### Operator schedule slots
```php
Schema::create('activation_schedules', function (Blueprint $table) {
    $table->id();
    $table->foreignId('activation_id')->constrained()->cascadeOnDelete();
    $table->foreignId('activation_operator_id')->constrained()->cascadeOnDelete();
    $table->dateTime('start_at');
    $table->dateTime('end_at');
    $table->string('band', 10)->nullable();               // Assigned band
    $table->string('mode', 10)->nullable();                // Assigned mode
    $table->text('notes')->nullable();
    $table->timestamps();

    $table->index(['activation_id', 'start_at', 'end_at']);
});
```

### Activation QSOs
```php
Schema::create('activation_qsos', function (Blueprint $table) {
    $table->id();
    $table->foreignId('activation_id')->constrained()->cascadeOnDelete();
    $table->foreignId('activation_operator_id')->constrained();
    $table->foreignId('qso_id')->nullable()->constrained();
    $table->string('callsign', 20);
    $table->date('qso_date');
    $table->string('time_on', 6);
    $table->string('band', 10);
    $table->string('mode', 10);
    $table->string('rst_sent', 10)->nullable();
    $table->string('rst_rcvd', 10)->nullable();
    $table->string('operator_callsign', 20);              // Who was operating
    $table->timestamps();

    $table->index(['activation_id', 'callsign', 'band', 'mode']);
    $table->unique(['activation_id', 'callsign', 'band', 'mode', 'qso_date']);
});
```

## Statistics dashboard

```php
class ActivationStatsService
{
    public function getStats(Activation $activation): array
    {
        $qsos = $activation->activationQsos()->where('is_dupe', false);

        return [
            'total_qsos' => $qsos->count(),
            'unique_callsigns' => $qsos->distinct('callsign')->count('callsign'),
            'countries' => $activation->activationQsos()
                ->join('qsos', 'activation_qsos.qso_id', '=', 'qsos.id')
                ->distinct('qsos.dxcc')->count('qsos.dxcc'),
            'by_band' => $qsos->groupBy('band')
                ->selectRaw('band, COUNT(*) as total')
                ->pluck('total', 'band'),
            'by_mode' => $qsos->groupBy('mode')
                ->selectRaw('mode, COUNT(*) as total')
                ->pluck('total', 'mode'),
            'by_operator' => $qsos->groupBy('operator_callsign')
                ->selectRaw('operator_callsign, COUNT(*) as total')
                ->pluck('total', 'operator_callsign'),
            'by_date' => $qsos->groupBy('qso_date')
                ->selectRaw('qso_date, COUNT(*) as total')
                ->orderBy('qso_date')
                ->pluck('total', 'qso_date'),
        ];
    }
}
```

## Certificate generation

Certificates typically include:
- Activation callsign and event name
- Contacted operator's callsign
- Date, band, mode of contact
- Unique certificate number
- Signature or stamp image
- QSL confirmation reference

```php
class CertificateService
{
    public function isEligible(Activation $activation, string $callsign): bool
    {
        return $activation->activationQsos()
            ->where('callsign', strtoupper($callsign))
            ->exists();
    }

    public function generate(Activation $activation, string $callsign): Certificate
    {
        $qsos = $activation->activationQsos()
            ->where('callsign', strtoupper($callsign))
            ->orderBy('qso_date')
            ->get();

        return Certificate::create([
            'activation_id' => $activation->id,
            'callsign' => strtoupper($callsign),
            'certificate_number' => $this->nextNumber($activation),
            'qso_count' => $qsos->count(),
            'bands_worked' => $qsos->pluck('band')->unique()->values(),
            'modes_worked' => $qsos->pluck('mode')->unique()->values(),
            'first_qso_date' => $qsos->first()->qso_date,
        ]);
    }
}
```

## Public activation page features

- Real-time QSO counter and band/mode breakdown
- World map with contacted stations plotted
- Operator schedule with current/next operator
- Online log search (check if your call is in the log)
- Certificate download for confirmed contacts
- ADIF export for the activation

---
name: ham-award-manager
description: Amateur radio award and diploma management system design for Laravel, including award rules, progress tracking, QSO matching, claim verification, certificate generation, and support for DXCC, WAZ, WAS, IOTA, SOTA, POTA, WWFF, and custom awards
---

## What I do

- Design database schemas for award programs and rules
- Implement award progress tracking against QSO logs
- Match QSOs to award requirements automatically
- Handle multi-tier awards (bronze/silver/gold, endorsements)
- Build award claim and verification workflows
- Generate award certificates and progress reports
- Support standard awards (DXCC, WAZ, WAS, IOTA, SOTA, POTA, WWFF) and custom awards

## Standard award programs

### DXCC (DX Century Club)
- **Requirement**: Confirm QSOs with 100+ DXCC entities
- **Endorsements**: Stickers for additional entities (150, 200, 250, etc.)
- **Band endorsements**: Mixed, per-band (160M through 6M), per-mode
- **Variants**: DXCC Phone, DXCC CW, DXCC Digital, DXCC Mixed, 5-Band DXCC, DXCC Challenge (total band-entities)
- **Confirmation**: LoTW or physical QSL card checking

### WAZ (Worked All Zones)
- **Requirement**: Confirm QSOs with all 40 CQ zones
- **Variants**: Per-band, per-mode, 5-Band WAZ
- **Confirmation**: QSL cards checked by CQ Magazine

### WAS (Worked All States)
- **Requirement**: Confirm QSOs with all 50 US states
- **Variants**: Per-band, per-mode, Triple Play (SSB+CW+Digital all 50)
- **Confirmation**: LoTW

### IOTA (Islands On The Air)
- **Requirement**: Accumulate IOTA island group credits
- **Tiers**: 100, 200, 300, 400, 500, 750, 1000 islands
- **Confirmation**: QSL cards or LoTW + IOTA database

### SOTA (Summits On The Air)
- **Activator**: Earn points by activating summits (1-10 points per summit)
- **Chaser**: Earn points by working activators on summits
- **Tiers**: Various point thresholds (Mountain Goat at 1000 activator points, Shack Sloth at 1000 chaser points)
- **Confirmation**: Self-reporting via SOTA database, spot verification

### POTA (Parks On The Air)
- **Activator**: Minimum 10 QSOs from a park to count
- **Hunter**: Work activators in parks
- **Awards**: Various tiers by park count
- **Confirmation**: POTA database matching

### WWFF (World Wide Flora & Fauna)
- **Activator**: Minimum 44 QSOs from a reference to count
- **Hunter**: Work activators in WWFF references
- **Confirmation**: WWFF LogSearch

## Database design

### Award programs
```php
Schema::create('award_programs', function (Blueprint $table) {
    $table->id();
    $table->string('code', 30)->unique();            // DXCC, WAZ, WAS, IOTA, etc.
    $table->string('name');                           // "DX Century Club"
    $table->string('sponsor');                        // ARRL, CQ Magazine, RSGB, etc.
    $table->text('description')->nullable();
    $table->string('website_url')->nullable();
    $table->enum('confirmation_type', ['lotw', 'qsl', 'self', 'database', 'mixed']);
    $table->enum('tracking_type', ['entities', 'zones', 'states', 'references', 'points', 'grids']);
    $table->boolean('is_active')->default(true);
    $table->boolean('is_custom')->default(false);     // User-created awards
    $table->timestamps();
});
```

### Award tiers / variants
```php
Schema::create('award_tiers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('award_program_id')->constrained()->cascadeOnDelete();
    $table->string('name');                           // "DXCC Mixed", "DXCC 5-Band", "Gold"
    $table->string('code', 30);
    $table->unsignedInteger('threshold');              // 100 entities, 40 zones, etc.
    $table->string('band_requirement')->nullable();    // NULL=any, ALL=all bands, specific band
    $table->string('mode_requirement')->nullable();    // NULL=any, specific mode
    $table->json('additional_rules')->nullable();      // Extra rules as JSON
    $table->unsignedSmallInteger('sort_order')->default(0);
    $table->timestamps();

    $table->unique(['award_program_id', 'code']);
});
```

### Award references (the things to collect)
```php
Schema::create('award_references', function (Blueprint $table) {
    $table->id();
    $table->foreignId('award_program_id')->constrained()->cascadeOnDelete();
    $table->string('reference_code', 30);             // Entity number, zone number, state, IOTA ref
    $table->string('name');                           // "Switzerland", "Zone 14", "California", "EU-001"
    $table->unsignedSmallInteger('points')->default(1); // Points per reference (SOTA)
    $table->boolean('is_active')->default(true);       // Some DXCC entities are deleted
    $table->date('valid_from')->nullable();
    $table->date('valid_to')->nullable();
    $table->json('metadata')->nullable();              // Extra data (continent, coordinates, etc.)
    $table->timestamps();

    $table->unique(['award_program_id', 'reference_code']);
    $table->index('reference_code');
});
```

### User award progress
```php
Schema::create('user_award_progress', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('award_tier_id')->constrained()->cascadeOnDelete();
    $table->unsignedInteger('confirmed_count')->default(0);
    $table->unsignedInteger('worked_count')->default(0);
    $table->decimal('percentage', 5, 2)->default(0);
    $table->enum('status', ['in_progress', 'eligible', 'claimed', 'granted']);
    $table->date('eligible_date')->nullable();
    $table->date('claimed_date')->nullable();
    $table->date('granted_date')->nullable();
    $table->string('certificate_number')->nullable();
    $table->timestamps();

    $table->unique(['user_id', 'award_tier_id']);
});
```

### QSO-to-reference matching
```php
Schema::create('award_qso_credits', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('award_program_id')->constrained();
    $table->foreignId('award_reference_id')->constrained();
    $table->foreignId('qso_id')->constrained();
    $table->string('band', 10);
    $table->string('mode', 10);
    $table->boolean('confirmed')->default(false);     // QSL/LoTW confirmed
    $table->enum('confirmation_source', ['lotw', 'qsl', 'eqsl', 'self', 'database'])->nullable();
    $table->date('confirmation_date')->nullable();
    $table->timestamps();

    $table->unique(['user_id', 'award_program_id', 'award_reference_id', 'band', 'mode']);
    $table->index(['user_id', 'award_program_id', 'confirmed']);
});
```

## Award progress service

```php
class AwardProgressService
{
    public function calculateProgress(User $user, AwardTier $tier): UserAwardProgress
    {
        $program = $tier->awardProgram;

        $query = AwardQsoCredit::where('user_id', $user->id)
            ->where('award_program_id', $program->id);

        // Apply band filter
        if ($tier->band_requirement && $tier->band_requirement !== 'ALL') {
            $query->where('band', $tier->band_requirement);
        }

        // Apply mode filter
        if ($tier->mode_requirement) {
            $query->where('mode', $tier->mode_requirement);
        }

        $worked = (clone $query)->distinct('award_reference_id')->count('award_reference_id');
        $confirmed = (clone $query)->where('confirmed', true)
            ->distinct('award_reference_id')->count('award_reference_id');

        $progress = UserAwardProgress::updateOrCreate(
            ['user_id' => $user->id, 'award_tier_id' => $tier->id],
            [
                'worked_count' => $worked,
                'confirmed_count' => $confirmed,
                'percentage' => min(100, ($confirmed / max(1, $tier->threshold)) * 100),
                'status' => $confirmed >= $tier->threshold ? 'eligible' : 'in_progress',
            ]
        );

        return $progress;
    }

    public function matchQsoToAwards(Qso $qso, User $user): void
    {
        // DXCC matching
        if ($qso->dxcc) {
            $this->creditReference($user, 'DXCC', (string) $qso->dxcc, $qso);
        }

        // CQ Zone matching
        if ($qso->cqz) {
            $this->creditReference($user, 'WAZ', (string) $qso->cqz, $qso);
        }

        // US State matching
        if ($qso->state && $qso->dxcc === 291) {
            $this->creditReference($user, 'WAS', $qso->state, $qso);
        }

        // IOTA matching
        if ($qso->iota) {
            $this->creditReference($user, 'IOTA', $qso->iota, $qso);
        }

        // SOTA matching
        if ($qso->sota_ref) {
            $this->creditReference($user, 'SOTA', $qso->sota_ref, $qso);
        }

        // POTA matching
        if ($qso->pota_ref) {
            $this->creditReference($user, 'POTA', $qso->pota_ref, $qso);
        }
    }
}
```

## Custom award builder

Users should be able to define their own awards:
- **Work all cantons**: Work stations in all 26 Swiss cantons
- **Work all DOKs**: Work all DARC DOK districts
- **Band challenge**: Work 100 entities on each of 6 bands
- **Mode explorer**: Work 50 countries on each mode (SSB, CW, FT8)
- **Marathon**: Most unique DXCC entities in a calendar year

Custom awards use the same schema — just set `is_custom = true` on the award_program and let the user define their own references and thresholds.

## Progress dashboard features

- Overall progress bars per award tier
- Band/mode matrix showing worked vs confirmed
- Missing references list (what you still need)
- Recent credits and confirmations
- Comparison with community averages
- Export progress reports as PDF

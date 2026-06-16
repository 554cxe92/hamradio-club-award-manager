---
name: laravel-php
description: Laravel PHP application development including routing, controllers, models, migrations, Eloquent ORM, middleware, service providers, facades, artisan commands, and Laravel best practices
---

## What I do

- Write Laravel controllers, models, migrations, seeders, and factories
- Design Eloquent relationships (hasMany, belongsTo, morphTo, polymorphic, pivot tables)
- Create and optimize database migrations with proper indexes and foreign keys
- Build middleware, form requests, and validation rules
- Implement service classes, repositories, and action patterns
- Write artisan commands and scheduled tasks
- Configure routes (web, API, resource routes, route model binding)
- Use Laravel collections, query scopes, accessors, mutators, and casts

## Conventions

- Follow PSR-12 coding style
- Use strict types: `declare(strict_types=1);` in all PHP files
- Type-hint all method parameters and return types
- Use enums (PHP 8.1+) instead of constants for fixed value sets
- Prefer Eloquent query scopes over raw queries
- Use form request classes for validation, not inline validation
- Name migrations descriptively: `create_qsos_table`, `add_band_to_qsos_table`
- Use `$fillable` on models, never `$guarded = []`

## Project structure

```
app/
├── Actions/           # Single-responsibility action classes
├── Http/
│   ├── Controllers/   # Thin controllers, delegate to actions/services
│   ├── Middleware/
│   └── Requests/      # Form request validation
├── Models/            # Eloquent models with relationships and scopes
├── Services/          # Business logic services
├── Enums/             # PHP 8.1 enums
└── Observers/         # Model observers
database/
├── migrations/
├── seeders/
└── factories/
```

## Common patterns

### Resource controller
```php
class QsoController extends Controller
{
    public function index(QsoFilterRequest $request): View
    {
        $qsos = Qso::query()
            ->with(['contact', 'band', 'mode'])
            ->filter($request->validated())
            ->latest('qso_date')
            ->paginate(25);

        return view('qsos.index', compact('qsos'));
    }
}
```

### Eloquent scopes
```php
public function scopeOnBand(Builder $query, string $band): Builder
{
    return $query->where('band', $band);
}

public function scopeDateRange(Builder $query, Carbon $from, Carbon $to): Builder
{
    return $query->whereBetween('qso_date', [$from, $to]);
}
```

### Action class
```php
class ImportAdifAction
{
    public function execute(string $filePath, User $user): ImportResult
    {
        // Single responsibility, testable, reusable
    }
}
```

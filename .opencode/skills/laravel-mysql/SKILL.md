---
name: laravel-mysql
description: MySQL database design, Laravel migrations, query optimization, indexing strategies, and Eloquent performance tuning for Laravel applications
---

## What I do

- Design normalized database schemas for Laravel applications
- Write migrations with proper column types, indexes, and foreign keys
- Optimize slow queries using EXPLAIN, indexes, and query restructuring
- Prevent N+1 problems with eager loading strategies
- Handle large datasets with chunking, cursor, and lazy collections
- Configure MySQL for development and production (my.cnf tuning)
- Design pivot tables and polymorphic relationship schemas

## Migration conventions

- Always set charset to utf8mb4 for full Unicode support
- Use `unsignedBigInteger` for foreign keys matching `id` columns
- Add composite indexes for columns frequently queried together
- Use `after()` to maintain logical column order
- Add `index()` to any column used in WHERE, ORDER BY, or JOIN
- Use `softDeletes()` when records should be recoverable

## Patterns

### Well-indexed migration
```php
Schema::create('qsos', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('callsign', 20)->index();
    $table->date('qso_date');
    $table->string('time_on', 6);
    $table->string('band', 10);
    $table->string('mode', 10);
    $table->string('submode', 10)->nullable();
    $table->decimal('freq', 12, 6)->nullable();
    $table->string('rst_sent', 10)->nullable();
    $table->string('rst_rcvd', 10)->nullable();
    $table->string('gridsquare', 8)->nullable();
    $table->unsignedSmallInteger('dxcc')->nullable()->index();
    $table->string('country', 60)->nullable();
    $table->string('contest_id', 50)->nullable()->index();
    $table->string('srx', 20)->nullable();
    $table->string('stx', 20)->nullable();
    $table->text('comment')->nullable();
    $table->timestamps();
    $table->softDeletes();

    $table->index(['user_id', 'qso_date']);
    $table->index(['user_id', 'callsign']);
    $table->index(['user_id', 'contest_id', 'qso_date']);
    $table->unique(['user_id', 'callsign', 'qso_date', 'time_on', 'band', 'mode']);
});
```

### Preventing N+1
```php
// Bad - N+1 queries
$qsos = Qso::all();
foreach ($qsos as $qso) {
    echo $qso->user->callsign;  // Query per iteration
}

// Good - eager load
$qsos = Qso::with(['user', 'band', 'mode'])->get();

// Good - constrained eager load
$qsos = Qso::with(['awards' => fn ($q) => $q->where('confirmed', true)])->get();
```

### Chunking large datasets
```php
// For processing (low memory)
Qso::where('contest_id', 'CQWW')
    ->chunkById(500, function ($qsos) {
        foreach ($qsos as $qso) {
            // process
        }
    });

// For read-only iteration (lazy cursor)
foreach (Qso::where('user_id', $userId)->lazy(500) as $qso) {
    // one row in memory at a time
}
```

### Raw query for complex aggregations
```php
$stats = DB::table('qsos')
    ->select([
        'band',
        DB::raw('COUNT(*) as total'),
        DB::raw('COUNT(DISTINCT callsign) as unique_calls'),
        DB::raw('COUNT(DISTINCT dxcc) as countries'),
    ])
    ->where('user_id', $userId)
    ->groupBy('band')
    ->orderByDesc('total')
    ->get();
```

## MySQL tuning tips

- `innodb_buffer_pool_size` = 70-80% of available RAM for dedicated DB servers
- `slow_query_log = 1` and `long_query_time = 1` to find slow queries
- Use `EXPLAIN ANALYZE` (MySQL 8.0+) to understand query execution plans
- Avoid `SELECT *` — specify only needed columns for large tables
- Use `FORCE INDEX` sparingly and only when the optimizer makes a poor choice

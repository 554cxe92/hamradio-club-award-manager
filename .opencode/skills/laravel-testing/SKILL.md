---
name: laravel-testing
description: Laravel unit tests and feature tests using PHPUnit and Pest, including model factories, database assertions, HTTP tests, mocking, and test-driven development patterns
---

## What I do

- Write unit tests for models, services, actions, and utility classes
- Write feature tests for HTTP endpoints, middleware, and full request lifecycles
- Create model factories with states for test data generation
- Use database assertions (assertDatabaseHas, assertDatabaseCount, assertSoftDeleted)
- Mock external services, APIs, and mail/notifications
- Test file uploads, queue jobs, events, and scheduled commands
- Structure test suites with proper setup, teardown, and data providers

## Conventions

- Use `RefreshDatabase` trait for feature tests that need the database
- Use `WithFaker` when generating random test data
- Name tests descriptively: `test_user_can_import_adif_file()` or `it_imports_adif_file()`
- One assertion concept per test method (multiple assertions are fine if testing one behavior)
- Use factories with states, never insert raw DB data in tests
- Group tests by feature in subdirectories: `tests/Feature/Qso/`, `tests/Feature/Contest/`
- Test both happy path and edge cases (validation errors, unauthorized access, empty data)

## Test structure

```
tests/
├── Unit/
│   ├── Models/
│   ├── Services/
│   ├── Actions/
│   └── Rules/
├── Feature/
│   ├── Qso/
│   ├── Contest/
│   ├── Award/
│   └── Auth/
└── TestCase.php
```

## Patterns

### Feature test for a controller endpoint
```php
class QsoImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_import_valid_adif_file(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent(
            'contest.adi',
            $this->validAdifContent()
        );

        $response = $this->actingAs($user)
            ->post(route('qsos.import'), ['file' => $file]);

        $response->assertRedirect(route('qsos.index'));
        $this->assertDatabaseCount('qsos', 3);
        $this->assertDatabaseHas('qsos', [
            'user_id' => $user->id,
            'callsign' => 'DL1ABC',
        ]);
    }

    public function test_import_rejects_invalid_file_type(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('data.pdf', 100);

        $response = $this->actingAs($user)
            ->post(route('qsos.import'), ['file' => $file]);

        $response->assertSessionHasErrors('file');
        $this->assertDatabaseCount('qsos', 0);
    }
}
```

### Unit test for a service
```php
class AdifParserTest extends TestCase
{
    public function test_parses_standard_adif_record(): void
    {
        $parser = new AdifParser();
        $adif = '<call:6>DL1ABC<band:3>20M<mode:3>SSB<qso_date:8>20240115<time_on:4>1423<eor>';

        $records = $parser->parse($adif);

        $this->assertCount(1, $records);
        $this->assertEquals('DL1ABC', $records[0]['call']);
        $this->assertEquals('20M', $records[0]['band']);
        $this->assertEquals('SSB', $records[0]['mode']);
    }

    /** @dataProvider invalidAdifProvider */
    public function test_handles_malformed_adif(string $input, string $expectedError): void
    {
        $parser = new AdifParser();

        $this->expectException(AdifParseException::class);
        $this->expectExceptionMessage($expectedError);

        $parser->parse($input);
    }

    public static function invalidAdifProvider(): array
    {
        return [
            'missing eor' => ['<call:6>DL1ABC', 'Unterminated record'],
            'invalid length' => ['<call:abc>DL1ABC<eor>', 'Invalid data length'],
            'empty input' => ['', 'No records found'],
        ];
    }
}
```

### Factory with states
```php
class QsoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'callsign' => $this->faker->regexify('[A-Z]{1,2}[0-9][A-Z]{1,3}'),
            'qso_date' => $this->faker->dateTimeBetween('-1 year'),
            'time_on' => $this->faker->time('Hi'),
            'band' => $this->faker->randomElement(['160M','80M','40M','20M','15M','10M']),
            'mode' => $this->faker->randomElement(['SSB','CW','FT8','RTTY']),
            'rst_sent' => '59',
            'rst_rcvd' => '59',
        ];
    }

    public function ft8(): static
    {
        return $this->state(['mode' => 'FT8', 'rst_sent' => '-10', 'rst_rcvd' => '-12']);
    }

    public function contest(string $name = 'CQWW'): static
    {
        return $this->state([
            'contest_id' => $name,
            'srx' => $this->faker->numberBetween(1, 2000),
            'stx' => $this->faker->numberBetween(1, 2000),
        ]);
    }
}
```

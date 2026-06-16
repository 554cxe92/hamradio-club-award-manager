---
name: laravel-test-automation
description: Laravel test automation including CI/CD pipelines, GitHub Actions, GitLab CI, test coverage reporting, parallel testing, database seeding for tests, automated code quality checks with PHPStan, Pint, and pre-commit hooks
---

## What I do

- Set up CI/CD pipelines for Laravel with GitHub Actions or GitLab CI
- Configure PHPUnit with coverage reporting (Xdebug, PCOV)
- Run tests in parallel for faster feedback
- Integrate static analysis (PHPStan, Larastan) and code style (Pint, PHP CS Fixer)
- Set up pre-commit hooks with GrumPHP or Husky
- Configure test databases, seeders, and environment for CI
- Automate browser testing with Laravel Dusk
- Build Docker-based CI pipelines matching the dev environment

## GitHub Actions workflow

```yaml
name: Tests

on:
  push:
    branches: [main, develop]
  pull_request:
    branches: [main, develop]

jobs:
  tests:
    runs-on: ubuntu-latest

    services:
      mysql:
        image: mysql:8.0
        env:
          MYSQL_ROOT_PASSWORD: password
          MYSQL_DATABASE: testing
        ports:
          - 3306:3306
        options: >-
          --health-cmd="mysqladmin ping"
          --health-interval=10s
          --health-timeout=5s
          --health-retries=3

      redis:
        image: redis:7-alpine
        ports:
          - 6379:6379

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: mbstring, pdo_mysql, zip, gd, intl, bcmath, redis
          coverage: pcov

      - name: Cache Composer
        uses: actions/cache@v4
        with:
          path: vendor
          key: composer-${{ hashFiles('composer.lock') }}
          restore-keys: composer-

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist

      - name: Copy env
        run: cp .env.ci .env

      - name: Generate key
        run: php artisan key:generate

      - name: Run migrations
        run: php artisan migrate --force

      - name: Run tests with coverage
        run: php artisan test --coverage --min=80 --coverage-clover=coverage.xml

      - name: Upload coverage
        uses: codecov/codecov-action@v4
        with:
          files: coverage.xml
          fail_ci_if_error: false

  code-quality:
    runs-on: ubuntu-latest

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist

      - name: Check code style
        run: ./vendor/bin/pint --test

      - name: Run PHPStan
        run: ./vendor/bin/phpstan analyse --memory-limit=512M

  dusk:
    runs-on: ubuntu-latest
    needs: tests

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist

      - name: Install Chrome driver
        run: php artisan dusk:chrome-driver --detect

      - name: Start Chrome
        run: google-chrome-stable --headless --disable-gpu --remote-debugging-port=9222 &

      - name: Run Dusk
        env:
          APP_URL: http://127.0.0.1:8000
        run: |
          php artisan serve --no-reload &
          php artisan dusk

      - name: Upload Dusk failures
        if: failure()
        uses: actions/upload-artifact@v4
        with:
          name: dusk-screenshots
          path: tests/Browser/screenshots
```

## GitLab CI pipeline

```yaml
stages:
  - quality
  - test
  - dusk

variables:
  MYSQL_ROOT_PASSWORD: password
  MYSQL_DATABASE: testing
  DB_HOST: mysql
  DB_DATABASE: testing
  DB_USERNAME: root
  DB_PASSWORD: password

.php-base:
  image: php:8.3-cli
  before_script:
    - apt-get update && apt-get install -y git unzip libzip-dev libpng-dev libicu-dev
    - docker-php-ext-install pdo_mysql zip gd intl bcmath
    - curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
    - composer install --no-interaction

code-style:
  extends: .php-base
  stage: quality
  script:
    - ./vendor/bin/pint --test

phpstan:
  extends: .php-base
  stage: quality
  script:
    - ./vendor/bin/phpstan analyse --memory-limit=512M

phpunit:
  extends: .php-base
  stage: test
  services:
    - mysql:8.0
    - redis:7-alpine
  script:
    - cp .env.ci .env
    - php artisan key:generate
    - php artisan migrate --force
    - php artisan test --coverage --min=80
  coverage: '/Cov:.*?(\d+\.\d+%)/'
  artifacts:
    reports:
      junit: report.xml
```

## CI environment file

```env
# .env.ci
APP_NAME=Testing
APP_ENV=testing
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=testing
DB_USERNAME=root
DB_PASSWORD=password

CACHE_DRIVER=array
QUEUE_CONNECTION=sync
SESSION_DRIVER=array
MAIL_MAILER=array

BROADCAST_DRIVER=null
FILESYSTEM_DISK=local
```

## PHPUnit configuration

```xml
<!-- phpunit.xml -->
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
         failOnRisky="true"
         failOnWarning="true">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
        <testsuite name="Browser">
            <directory>tests/Browser</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
        </include>
        <exclude>
            <directory>app/Console</directory>
            <directory>app/Exceptions</directory>
            <directory>app/Providers</directory>
        </exclude>
    </source>
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="DB_CONNECTION" value="mysql"/>
        <env name="DB_DATABASE" value="testing"/>
        <env name="CACHE_DRIVER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="MAIL_MAILER" value="array"/>
    </php>
</phpunit>
```

## Parallel testing

```bash
# Install parallel testing package
composer require brianium/paratest --dev

# Run tests in parallel (uses number of CPU cores)
php artisan test --parallel

# With specific process count
php artisan test --parallel --processes=4

# Parallel with coverage
php artisan test --parallel --coverage --min=80
```

Each parallel process gets its own test database (`testing_1`, `testing_2`, etc.) — Laravel handles this automatically. Make sure your CI creates them:

```bash
# In CI setup step
for i in 1 2 3 4; do
  mysql -u root -ppassword -e "CREATE DATABASE IF NOT EXISTS testing_$i;"
done
```

## PHPStan / Larastan configuration

```neon
# phpstan.neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
    level: 6
    ignoreErrors:
        # Add project-specific ignores here
    excludePaths:
        - app/Console/Kernel.php
    checkMissingIterableValueType: false
```

## Laravel Pint configuration

```json
{
    "preset": "laravel",
    "rules": {
        "declare_strict_types": true,
        "ordered_imports": {
            "sort_algorithm": "alpha"
        },
        "no_unused_imports": true,
        "single_trait_insert_per_statement": true,
        "trailing_comma_in_multiline": {
            "elements": ["arguments", "arrays", "parameters"]
        }
    }
}
```

## GrumPHP pre-commit hooks

```yaml
# grumphp.yml
grumphp:
    tasks:
        phpstan:
            configuration: phpstan.neon
            memory_limit: 512M
        phpcsfixer:
            config: .php-cs-fixer.php
            allow_risky: true
        phpunit:
            testsuite: Unit
            always_execute: true
        composer:
            no_check_lock: true
```

```bash
# Install
composer require --dev phpro/grumphp
# Hooks are auto-installed via composer plugin
```

## Laravel Dusk setup

```bash
# Install
composer require --dev laravel/dusk
php artisan dusk:install

# Run browser tests
php artisan dusk

# Run specific test
php artisan dusk --filter=QsoImportBrowserTest

# Run in headed mode for debugging
php artisan dusk --browse
```

### Dusk test example
```php
class QsoImportBrowserTest extends DuskTestCase
{
    public function test_user_can_import_adif_via_browser(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                ->visit(route('qsos.import'))
                ->attach('file', __DIR__ . '/fixtures/test.adi')
                ->press('Import')
                ->waitForText('Import complete')
                ->assertSee('3 QSOs imported')
                ->visit(route('qsos.index'))
                ->assertSee('DL1ABC');
        });
    }
}
```

## Test database seeding strategy

```php
// tests/TestCase.php
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, RefreshDatabase;

    protected bool $seed = false; // Don't seed by default

    protected function setUp(): void
    {
        parent::setUp();

        // Shared setup: bands, modes, DXCC entities
        // Use a fast seeder for reference data
        $this->seed(ReferenceDataSeeder::class);
    }
}
```

```php
// database/seeders/ReferenceDataSeeder.php
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        // Use insert() not create() for speed in tests
        Band::insert([
            ['name' => '160M', 'lower_mhz' => 1.8, 'upper_mhz' => 2.0],
            ['name' => '80M', 'lower_mhz' => 3.5, 'upper_mhz' => 4.0],
            ['name' => '40M', 'lower_mhz' => 7.0, 'upper_mhz' => 7.3],
            // ...
        ]);
    }
}
```

## Makefile for convenience

```makefile
.PHONY: test lint analyse ci

test:
	docker compose exec app php artisan test

test-parallel:
	docker compose exec app php artisan test --parallel

test-coverage:
	docker compose exec app php artisan test --coverage --min=80

lint:
	docker compose exec app ./vendor/bin/pint

lint-check:
	docker compose exec app ./vendor/bin/pint --test

analyse:
	docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=512M

dusk:
	docker compose exec app php artisan dusk

ci: lint-check analyse test
```

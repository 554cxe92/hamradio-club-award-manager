# HAM Radio Club Award Manager

A Laravel 13 web application for managing HAM radio special-event activations. Operators upload ADIF log files, the system tracks QSOs, checks diploma eligibility, and generates award PDFs.

Originally a Next.js app, rewritten as a full-stack Laravel/Docker project.

## Features

- ADIF log file upload and parsing
- QSO deduplication, band/mode and date-range filtering
- Diploma eligibility checker with configurable conditions per event
- Award PDF generation overlaid on custom PDF templates (FPDI)
- Admin panel: manage events, users, awards, logs, diploma templates
- On-behalf-of ADIF upload by admins
- Operator profile management (callsign, name, email)
- Activity planner with time-slot reservation and QSO filtering
- LoTW submission (direct PHP OpenSSL signing — no tqsl binary required)
- QRZ.com integration
- Multi-language UI (EN / DE / FR / IT)
- Callsign search with HTMX live results
- Password reset with email or admin-generated link

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.5, Laravel 13 |
| Database | MariaDB 10.11 |
| Web server | Nginx 1.25 |
| PDF generation | FPDI (free) + FPDF |
| Frontend interactivity | HTMX 1.9, Alpine.js 3.x, flatpickr, Chart.js 4 (jsDelivr, pinned + SRI) |
| CSS | Tailwind CSS (CDN) |
| Container runtime | Docker + Docker Compose |

## Requirements

- Docker and Docker Compose
- Make

No PHP, Composer, or npm installation needed on the host — everything runs inside Docker.

## Quick Start

```bash
# 1. Copy environment file
make init

# 2. Build images and start all services
make up
```

The app is now running at:
- **App**: http://localhost:8090
- **phpMyAdmin**: http://localhost:8091 (root / rootsecret)

The first registered user automatically gets `role = admin`.

## Make Targets

Run `make help` at any time to see the full list with descriptions.

All commands run from the project root (where `Makefile` lives).

### Setup & Lifecycle

```bash
make init                # First-time: copy .env.example → .env
make up                  # Pin CDN assets, build (if needed) + start all containers; tails app logs
make down                # Stop all containers
make restart             # Restart app container only
make build               # Pin CDN assets + rebuild Docker images (incremental)
make rebuild             # Pin CDN assets + force-rebuild all images (no cache)
make cdn-pin             # Pin CDN JS/CSS to the newest version in range + SRI hash
make cdn-check           # Show pending CDN pin changes without writing
make fresh               # Destroy all containers + volumes and start fresh
```

### Shell Access

```bash
make shell               # bash in app container (as www-data)
make shell-root          # bash in app container (as root)
make db-shell            # MySQL CLI
```

### Logs

```bash
make logs                # Tail all container logs
make logs-app            # Tail PHP-FPM logs only
make logs-nginx          # Tail Nginx logs only
```

### Laravel

```bash
make artisan CMD="route:list"        # Any artisan command
make migrate                         # Run pending migrations
make migrate-fresh                   # Drop all tables + re-migrate
make migrate-fresh-seed              # Fresh migrate + seed
make seed                            # Run seeders only
make tinker                          # Laravel Tinker REPL
make cache-clear                     # Clear all caches (optimize:clear)
make route-list                      # List registered routes
```

### Composer

```bash
make composer CMD="require pkg/name" # Any composer command
make composer-install                # Install all Composer dependencies
```

### Testing

```bash
make test                # Run all PHPUnit tests
make test-unit           # Unit tests only
make test-full           # Unit tests + feature/integration tests
make test-db             # Create hb9vc_logbook_test database (run once after make up)
```

### Fonts

```bash
make font NAME=path/to/font.ttf
```

Converts a TTF or OTF font to FPDF format (`.php` + `.z`), copies the result to `src/storage/app/uploads/fonts/`, and auto-commits both files to the current git branch. Font files are committed to git so they ship with the app and avoid `proc_open` issues on shared hosting.

### Security headers

`App\Http\Middleware\SecurityHeaders` (registered globally) sets the browser security headers, so they are the same locally and on Plesk:

- **All responses:** `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS (see below). `X-Powered-By` is removed.
- **HTML pages only:** `X-Frame-Options: DENY`, `Cross-Origin-Opener-Policy` / `Cross-Origin-Resource-Policy: same-origin` and a Content-Security-Policy. Other responses skip these, because other sites embed the event status image and PDFs open in the browser viewer.
- **CSP:** scripts and styles may load only from the app itself, jsDelivr and the Tailwind CDN (plus the Matomo host when `MATOMO_ENABLED=true`). Also `object-src 'none'`, `base-uri 'self'`, `form-action 'self'` and `frame-ancestors 'none'`. `'unsafe-inline'` / `'unsafe-eval'` are still allowed, because of inline `<script>` blocks, inline event handlers, Alpine.js and Tailwind's Play CDN. A new external host (CDN, analytics, images) must be added in the middleware or the browser will block it.

| `.env` | Default | Effect |
|---|---|---|
| `CSP_REPORT_ONLY` | `false` | `true` sends the CSP as `Content-Security-Policy-Report-Only`: violations are logged in the browser console but nothing is blocked |
| `HSTS_ENABLED` | `true` when `APP_ENV=production` | Always send `Strict-Transport-Security`. On Plesk, TLS ends at the nginx proxy, so the request looks like HTTP to PHP. `public/.htaccess` forces HTTPS there. |

Static files never reach PHP. They get `nosniff` from `public/.htaccess` (Apache on Plesk) and `docker/nginx/default.conf` (local). `expose_php = Off` is set in `docker/php/php.ini` / `php-prod.ini`, and nginx has `server_tokens off`.

### CDN asset pinning

Alpine.js, flatpickr, Chart.js and htmx load from jsDelivr, pinned to an exact version with an SRI hash in `src/config/cdn.json`. Views use `config('cdn.<name>.url')` and `config('cdn.<name>.integrity')`; `CdnPinsTest` fails if a view loads a raw CDN URL.

`make up`, `make build` and `make rebuild` run `make cdn-pin` first. It moves each pin to the newest version in the asset's `range` (alpinejs `3`, flatpickr `latest`, chart.js `4`, htmx.org `1.9`) and re-hashes the file. It needs host `python3` + `curl`. When offline it keeps the current pins; set `CDN_PIN_STRICT=1` to fail instead. It refuses to update if the CDN serves different bytes for an unchanged version.

Workflow when `make up` prints `CDN pins updated: …`:

1. Test the app in the browser and run `make test`.
2. Commit `src/config/cdn.json`.
3. `make tag` / `make deploy` as usual.

`make deploy` uploads the working tree, so commit (or revert) a pin change before deploying. `make cdn-check` shows pending changes without writing. Tailwind's Play CDN (`cdn.tailwindcss.com`) is not pinned: it compiles CSS in the browser and can't use SRI.

### Release & Deploy

```bash
make tag               # Bump PATCH of APP_VERSION, merge develop→main,
                           # create vX.Y.Z tag, push (triggers CI build)
make tag BUMP=minor    # Bump MINOR version (e.g. 1.0.2 → 1.1.0)
make tag BUMP=major    # Bump MAJOR version (e.g. 1.0.2 → 2.0.0)

make precheck              # Fetch origin, report branch/divergence, abort if behind origin/develop
make deploy                # FTP-deploy src/ to Plesk via ephemeral container
make deploy TAG=v1.0.3     # Deploy and set APP_VERSION=v1.0.3 in server .env
make deploy DEPLOY_ENV=staging.env  # Use alternate credentials file
make smoke-t1              # Read-only Playwright smoke test on T1 staging (ephemeral container)
make smoke-prod            # Read-only Playwright smoke test on production (ephemeral container)
```

`make deploy` / `make deploy-t1` refuse to run on a dirty tree, when behind origin/develop, or when no Laravel bump is pending since the last release tag (`scripts/pending-bump.sh`). Run `make precheck` first; commit or sync before deploying.

`make deploy` requires a `deploy.env` file (copy from `deploy.env.example`) with FTP credentials and a `DEPLOY_TOKEN`. It runs `composer install --no-dev` inside an ephemeral `php:cli` container and uploads via `lftp`, then calls `/run-migrate` on the server to run pending migrations and clear caches.

#### DEPLOY_TOKEN

`DEPLOY_TOKEN` must be set in **both** `deploy.env` and `src/.env.production`. Without it, `/run-migrate` returns 403 and caches are never cleared after deployment, causing HTTP 500 errors on routes or classes introduced in the new release.

#### Protected server-side endpoints

These routes bypass all middleware and are protected by `?token=DEPLOY_TOKEN`:

| Endpoint | Purpose |
|---|---|
| `/run-migrate?token=…` | Runs `migrate --force` then `optimize:clear` + `optimize`. Called automatically by `make deploy`. Returns HTTP 500 if migration fails. |
| `/log-tail?token=…&lines=N` | Returns the last N lines of `storage/logs/laravel.log`. Useful for diagnosing 500s without SSH access. |
| `/run-fresh?token=…&confirm=yes` | **Destructive.** Drops all tables, re-runs all migrations, clears caches. Use for a full production DB reset. Remove from `routes/web.php` after use. |
| `/run-schedule?token=…` | Runs scheduled tasks based on configured frequencies. Intended for external cron services like cron-job.org. |

| Endpoint | Purpose |
|---|---|
| `/run-migrate?token=…` | Runs `migrate --force` then `optimize:clear` + `optimize`. Called automatically by `make deploy`. Returns HTTP 500 if migration fails. |
| `/log-tail?token=…&lines=N` | Returns the last N lines of `storage/logs/laravel.log`. Useful for diagnosing 500s without SSH access. |
| `/run-fresh?token=…&confirm=yes` | **Destructive.** Drops all tables, re-runs all migrations, clears caches. Use for a full production DB reset. Remove from `routes/web.php` after use. |

## Architecture Overview

```
Browser → Nginx (port 8090) → PHP-FPM (port 9000) → Laravel
  ├── Public routes      → no auth required
  ├── /dashboard/*       → auth + password.changed middleware
  └── /admin/*           → auth + password.changed + admin middleware
```

### On-Air Status Image (Live Badge)

The application provides a dynamic, live-generated SVG image that indicates whether an event is currently "On Air" (has an active operator session). This image can be embedded in external websites or HAM radio profiles (like **QRZ.com**).

- **URL Format**: `https://your-domain.com/event/{slug}/status-image`
- **States**:
    - **ON AIR**: Displays a **pulsating red indicator** (animated SVG).
    - **OFF AIR**: Displays a static green indicator.
- **Cache**: The response headers include `Cache-Control: no-cache` to ensure the status is always current when the page is refreshed.

Operators can find the exact HTML snippet for their event on the event detail page.

### Key Services

| Service | Description |
|---|---|
| `AdifParser` | Parses raw ADIF text into PHP arrays; normalises modes |
| `AdifUploadService` | Full upload pipeline: filter, deduplicate, persist |
| `DiplomaService` | Eligibility checker and award mode classifier |
| `DiplomaGeneratorService` | FPDI PDF overlay with field mapping; caches generated PDFs |
| `LoTWService` | Signs ADIF directly in PHP via OpenSSL; uploads to lotw.arrl.org |
| `QrzService` | Submits QSOs to QRZ.com Logbook via API |

### Diploma PDF Templates

Templates must be **PDF version 1.4 or lower** (uncompressed page streams). Export from Inkscape or LibreOffice Draw as PDF 1.4.

Field mapping is configured per event as a JSON array of objects:

```json
[
  {"field": "callsign", "x": 105, "y": 148, "align": "C", "size": 24},
  {"field": "award_no", "x": 180, "y": 200, "align": "R", "size": 12},
  {"field": "text", "x": 105, "y": 220, "align": "C", "size": 10, "content": "Static text here"}
]
```

Supported field names: `callsign`, `award_no`, `mode`, `date`, `event_callsign`, `event_name`, `text`.

### Storage

A named Docker volume (`uploads`) is mounted at `/var/www/html/storage/app/uploads` and mapped to the `uploads` Laravel filesystem disk. Subdirectories:

- `templates/` — blank diploma PDF templates
- `diplomas/` — generated award PDFs
- `fonts/` — FPDF font files (committed to git)

## Configuration

Key environment variables (set in `.env` or `docker-compose.yml`):

| Variable | Default | Description |
|---|---|---|
| `CLUB_NAME` | `RACS Radioclub` | Club name shown in the UI |
| `CLUB_CALLSIGN` | `HB9VC` | Club callsign |
| `CLUB_GRIDSQUARE` | `JN46` | Maidenhead locator |
| `MAIL_MAILER` | `log` | `log`, `smtp`, or `resend` |
| `RESEND_API_KEY` | — | API key if using Resend for email |

## Development Notes

- **Route caching**: after adding new routes in dev run `make artisan CMD="route:clear"`. Closure-based routes (e.g. `/run-migrate`) cannot be serialised by `route:cache` — `optimize` will warn about these; this is expected and non-fatal.
- **MySQL JSON columns** cannot have DEFAULT values — they are `nullable()` in migrations; model defaults are set via `$attributes`.
- **Award numbering** is assigned atomically using `lockForUpdate()` inside a DB transaction.
- The admin panel uses Alpine.js for tabbed UI and modals; mutations use `fetch()` with `X-CSRF-TOKEN`.
- HTMX handles the callsign search and ADIF upload forms; responses are JSON intercepted client-side.
- **LoTW signing** is done entirely in PHP via `openssl_pkcs12_read` and `openssl_sign` — no tqsl binary or proxy needed. Works on standard shared PHP hosting.
- **Drop-column migrations** must use `Schema::hasColumn()` guards. Production may never have had a column if a prior migration in the same release failed. Pattern:
  ```php
  if (Schema::hasColumn('table', 'column')) {
      $table->dropColumn('column');
  }
  ```

## Deployment & Production Notes
- Production environment should use `APP_ENV=production` and `APP_DEBUG=false`.
- Ensure the `uploads` volume is backed up as it contains all generated awards and uploaded logs.
- For production database reset, use the `/run-fresh?token=…&confirm=yes` endpoint.
- For log viewing, use the `/log-tail?token=…&lines=N` endpoint.

## License

Copyright (C) 2026 Christian Ioiart (HB9HWY).

This project is licensed under the **GNU Affero General Public License v3.0 or later** (AGPLv3+). See the [LICENSE](LICENSE) file for the full text.

In short: you are free to use, modify, and self-host this software, but if you run a modified version as a network service, you must make the modified source code available to your users (AGPLv3 §13). A "Source" link is provided in the app footer for this purpose — set `APP_SOURCE_URL` in your `.env` to point to your fork if you modify the code.

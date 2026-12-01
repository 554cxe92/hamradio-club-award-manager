# Changelog

All notable changes are documented here. Follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) conventions.

---

## [Unreleased] — develop

### Changed

- **`make tag` no longer merges `main` back into local `develop`.** The release commit (only `versions.env`) was merged into local `develop` but never pushed, so after every release local `develop` diverged from `origin/develop` and `git pull` failed. `APP_VERSION` on `develop` now lags behind the last release; nothing reads it there (deploys take the version from `TAG=` or branch@hash, and the next `make tag` bumps it on `main`).

### Security

- **Rate limits on login, registration and password reset** (the app had none; found while reviewing an authenticated OWASP ZAP scan):
  - **Login:** after 5 failed attempts for a callsign from one IP, that callsign is locked for that IP for 60 seconds, even for the correct password. A successful login resets the count. A member logging in from another IP is not affected. Each IP is also limited to 30 login attempts per minute across all callsigns.
  - **Forgot password:** 5 requests per minute per IP, and at most 3 reset mails per callsign per hour, so nobody can flood a member's mailbox. The form now shows errors (it showed none before).
  - **Register:** 10 per hour per IP (enough for a club evening on one Wi-Fi). **Reset password** (token form): 10 per minute per IP.
  - Over a limit, the form shows "Too many attempts. Please try again in N seconds." (en/de/fr/it).
- **AI propagation chat input checks** (found by an authenticated OWASP ZAP scan, which sent null bytes that the Venice API rejected, giving the user a 503):
  - A message with control characters (other than tab and line breaks), longer than 2000 characters or not a string gets a 422 with a clear error and is not sent to the AI API. The chat input has `maxlength="2000"`.
  - The chat history comes back from the browser, so it is cleaned instead of rejected: entries with a role other than user/assistant or non-string content are dropped, control characters are stripped and each entry is capped at 8000 characters.
  - **Rate limit:** at most 20 chat messages per user per minute (`AI_CHAT_PER_MINUTE`), since each one is a paid AI API call. Above that the chat shows "Too many messages, please wait a minute." (HTTP 429) and nothing is sent to the AI API. The scan had sent 1,620 messages in one hour.
- **No internal error details in responses** (found by an authenticated OWASP ZAP scan):
  - 19 error responses in 11 controllers passed `$e->getMessage()` to the client. The new `App\Support\UserFacingError` helper only shows messages from the app's own plain `\RuntimeException`s, which are written for the user. Database errors (`QueryException`/`PDOException` are `RuntimeException` subclasses), HTTP client errors and library errors are logged with a stack trace and replaced by a generic text.
  - Admin mail test: the mailer's message is still shown on purpose, since it is what the admin needs to fix the settings. It is now also logged.
  - The AI propagation chat (operators) returns a generic 503 and logs the cause.
  - Backup errors are now logged with the full exception, not only its message.
- **Font upload:** a missing or oversized file and an unparseable font now give 422 instead of 500. A font that fails conversion is deleted instead of left in `uploads/fonts/`.
- **nginx 1.25 → 1.30** (`nginx:1.30-alpine`, current stable line) in `docker-compose.yml` and `docker-compose-prod.yml`. 1.25 no longer gets security fixes. Plesk is not affected: it runs its own nginx.

- **HTTP security headers:** New `SecurityHeaders` middleware sets the following:
  - On HTML pages: Content-Security-Policy, `X-Frame-Options: DENY`, and COOP/CORP `same-origin`.
  - On every response: `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` and HSTS (production).

  It also removes `X-Powered-By`, and `expose_php = Off` and nginx `server_tokens off` hide the PHP and nginx versions. Static files get `nosniff` via `public/.htaccess`. `CSP_REPORT_ONLY` and `HSTS_ENABLED` can be set in `.env`. Found by an OWASP ZAP scan.
- **CDN assets pinned with SRI:** Alpine.js (`alpinejs@3.x.x`), flatpickr (unversioned) and Chart.js (`chart.js@4`) were loaded from floating CDN URLs, so upstream releases reached production without testing. All CDN JS/CSS (incl. htmx, moved from unpkg to jsDelivr) are now pinned to exact versions with sha384 integrity hashes in `src/config/cdn.json`. New `make cdn-pin` / `make cdn-check`; `make up`/`build`/`rebuild` refresh the pins to the newest version in range. `CdnPinsTest` enforces it. Found by an OWASP ZAP scan (SRI attribute missing).

### Fixed

- **500 errors on manipulated input** (found by an authenticated OWASP ZAP scan):
  - Profile and admin user `name` is now limited to 128 characters, and `email` to 191. The `users` columns are VARCHAR(191) (`Schema::defaultStringLength(191)`), but validation allowed 255, so longer values failed in SQL with "Data too long". Event `name` is limited to 191 for the same reason. The profile inputs have matching `maxlength` attributes.
  - `PATCH /dashboard/profile` without an `email` or `name` field no longer fails with "Undefined array key".
  - `StrongPassword` rejects non-string input. Before, `password[]=…` caused a TypeError in `strlen()`.
  - Login, register, forgot-password and profile views no longer crash in `htmlspecialchars()` when the old input holds an array (e.g. `callsign[]=…`).
  - New `MalformedInputTest` covers these cases.
- **User role update silent failure:** The role `<select>` and "force password change" checkbox in the admin Users tab called `patchUser()` which was never defined in the per-row Alpine.js component. The global component had `updateUserRole()` (different name, different scope), so all inline user updates silently failed — no request was ever sent to the server. Fixed by adding a `patchUser(id, data)` method directly to the per-row `x-data` block, consistent with the existing `save()` method in the same component.

- **Translations (DE / FR / IT):** Added all missing translation keys that existed in the EN reference file but were absent in the other three locales:
  - `cockpit.*` section (all 11 keys) — missing entirely from DE, FR, IT
  - `session.columnEvent`, `session.all`, `session.none`, `session.statusRunning`, `session.statusEnded`, `session.filterFrom`, `session.filterTo`, `session.filterAllBands`, `session.filterAllModes`, `session.clearFilter` — missing from DE, IT
  - `admin.showQsos`, `admin.qrzAllSynced`, `admin.tabLogbook` — missing from DE, FR, IT
  - `admin.schedule*` (26 keys) — missing from DE, IT

- **Migration safety:** `2026_04_25_000004_drop_reassignment_columns_from_rejected_qsos` now uses `Schema::hasColumn()` guards before dropping columns. Previously it would throw if the columns didn't exist on production (e.g. when a prior migration in the same release had failed and been rolled back).

- **Migration safety:** `2026_03_29_000004_create_swl_entries_table` now checks `information_schema` before calling `dropForeign(['parent_qso_id'])`. MySQL may silently skip creating a self-referential FK in some configurations, so the subsequent drop would throw `SQLSTATE[42000]: Can't DROP FOREIGN KEY … check that it exists`, breaking `migrate:fresh`.

- **Deploy hook `/run-migrate`:** Fixed a bug where a migration failure caused an early `return`, skipping `optimize:clear` and `optimize`. Stale route/config/view caches then caused HTTP 500 on all subsequent requests. Now `optimize:clear` always runs regardless of migration outcome. The endpoint also returns HTTP 500 (instead of 200) when migration fails, so `make deploy` correctly reports failure.

- **`.env.example`:** Added `DEPLOY_TOKEN=` entry with comment. Without this token set in both `deploy.env` and `src/.env.production`, the `/run-migrate` endpoint returns 403 and post-deploy cache clearing never happens.

### Added

- **13cm (2.4 GHz) satellite band support:** Added `13cm` to all band lists in the system — on-air session selector (`SessionController::BANDS`), event allowed-bands matrix, admin logbook band filter, and both Gantt charts (admin panel and public event page). Enables operators to register on-air sessions and log QSOs on the 13cm band, which is the uplink band for the QO-100 geostationary satellite transponder. Also corrected a pre-existing inconsistency where `70cm` was present in view band lists but missing from `SessionController::BANDS`, preventing operators from starting a 70cm on-air session from the cockpit.

- **QRZ status images dashboard:** New admin tab "QRZ Status" (`/admin/qrz-status`) that displays the on-air status image for all events. Admins can see the image URL, HTML embed code, and live preview for each event — even before the event starts. This allows admins to prepare their QRZ.com profile biography in advance.

- **`QrzStatusController`:** New controller for QRZ status dashboard with `index()` (view all events) and `getEventStatus()` (trigger QRZ sync for an event).

- **`/log-tail` endpoint:** `GET /log-tail?token=DEPLOY_TOKEN&lines=N` — returns the last N lines of `storage/logs/laravel.log` as plain text. Useful for diagnosing production errors without SSH access.

- **`/run-fresh` endpoint:** `GET /run-fresh?token=DEPLOY_TOKEN&confirm=yes` — drops all DB tables and re-runs all migrations (`migrate:fresh --force`), then clears caches. Protected by the same deploy token plus a required `confirm=yes` parameter. Intended for one-time use when a full DB reset is needed on production. Remove from `routes/web.php` after use.

---

## [1.7.4] — 2026-04-25

### Added

- Rejected QSO status and comment columns (three-way classification)
- Reason filter on rejected QSOs admin view
- Scheduled tasks infrastructure (`scheduled_tasks` + `scheduled_task_logs` tables)

### Changed

- Removed auto-reassignment workflow from rejected QSOs (columns `reassignment_timestamp`, `suggested_callsign` dropped)
- QRZ.com On Air status restricted to admin users only

---

## [1.7.0–1.7.3]

- SWL entry support (`swl_entries` table)
- Operator sessions (`operator_sessions` table, gridsquare column)
- DXCC enrichment pipeline and `DxccLookupService`
- Settings table with mail config override from DB
- Callbook integration (QRZ / HamQTH)
- On-Air status SVG badge endpoint
- Activity planner with time-slot reservations

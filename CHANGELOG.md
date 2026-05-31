# Changelog

All notable changes are documented here. Follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) conventions.

---

## [Unreleased] — develop

### Fixed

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

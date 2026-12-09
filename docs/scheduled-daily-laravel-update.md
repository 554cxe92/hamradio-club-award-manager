# Scheduled Daily Laravel Update — Hermes Cron Job

Daily automated pipeline that bumps Laravel to the latest in-range release and ships it to **T1 staging** — and stops there. Production (awards.hb9vc.ch) is **never** touched by the job.

> Implemented as a [Hermes Agent](https://hermes-agent.nousresearch.com/) cron job on the hermes-agent host. This document is the spec to paste into Hermes and the reference for reviewing the job.

## Trigger

- Cron: `0 7 * * *` (07:00 Europe/Zurich — adjust to taste)
- Delivery: wherever you want the result (Telegram, local file, etc.)

## Job prompt

```text
You are running the daily Laravel update pipeline for the hamradio-club-award-manager app
(Laravel 13 app, repo root = /path/to/hamradio-club-award-manager).

Steps:
1. Check the latest Laravel release on GitHub (https://github.com/laravel/framework/releases)
   and compare it to the version pinned in src/composer.lock.
2. If no newer 13.x release exists: report "No new Laravel release — nothing to do" and stop.
3. If a newer release exists:
   a. Run `make up` to ensure the containers are running.
   b. Run `make update` (bumps Laravel within the ^13.0 constraint) and review the diff of src/composer.lock.
   c. Commit the lock bump (plus src/config/cdn.json if it was dirtied by make up) to `develop` and push.
   d. Deploy to T1 staging: `make deploy-t1` (it refuses to run on a dirty tree — commit first).
      Verify the footer on https://t1-awards.hb9vc.ch shows the new commit hash.
   e. Run paced browser smoke tests against T1 (https://t1-awards.hb9vc.ch) with an agentic
      browser (Playwright/chromium-style): randomized 2–6 second pauses between actions; verify:
      home page loads with the footer showing the new commit, an event detail page renders,
      the HTMX callsign search resolves, and a basic read-only profile/logbook render.
      Do NOT mutate any data.
   f. If smoke tests fail: STOP immediately. Do not tag or deploy anywhere.
      Report the failure with the URL and what failed.
4. Do NOT run `make tag`, `make deploy`, `make deploy-t1` beyond step 3d, or anything else against
   production (awards.hb9vc.ch). That is a human-only step.
5. Report: Laravel version bumped to, T1 deploy commit, smoke-test result (pass/fail),
   and whether manual prod approval is still needed.

Credentials (deploy.env / deploy-t1.env) are never printed, quoted, or committed.
Never print, quote, or commit DEPLOY_TOKEN, APP_KEY, or server .env contents.
```

## Safeguards / notes

- The job intentionally attaches **no skill** (`hamradio-award-manager-release`) — that skill describes the full pipeline including tag and prod deploy, which must stay human-only. This prompt is self-contained with the explicit "do not deploy to prod" guard.
- `make deploy-t1` refuses to run on a dirty working tree (it prints the pinned Laravel version first) — the job commits the lock bump before deploying.
- The job will no-op when nothing changed, which is fine — it exits quickly.
- Automated prod deploy requires human approval — do not widen the automation beyond step 3.

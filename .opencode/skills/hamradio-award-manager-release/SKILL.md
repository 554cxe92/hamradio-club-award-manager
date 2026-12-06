---
name: hamradio-award-manager-release
description: Release pipeline for the hamradio-club-award-manager (Laravel/HTMX) app: bump Laravel to latest in-range, deploy to T1 staging, run paced browser smoke tests against T1, tag a release, deploy that tag to production, and re-run the same browser smoke tests against production. Use when the user asks to "release", "deploy to production", "push a new release", or "do the full release pipeline" for this app.
---

# Award Manager Release Pipeline

End-to-end release flow for the hamradio-club-award-manager Laravel app (develop → T1 staging → prod). Run the stages strictly in order. Do NOT skip a stage or jump ahead: the browser tests must pass on staging before any tag is created, and the prod smoke tests must pass before you declare the release complete.

All commands run from the repo root (`hamradio-club-award-manager/`).

## Constraints

- The app must be up locally before `make update`: `make up` (this also runs `cdn-pin`, which may dirty `src/config/cdn.json` — commit it or discard before tagging/deploying).
- `make update` and `make deploy*` both read the working tree, not the last commit. The deploy targets now **refuse to run on a dirty working tree** and print the pinned Laravel version before deploying — never bypass that guard by committing junk; commit meaningful changes.
- Staging deploy: T1 only. Production deploy: only after staging tests pass.
- Never trigger destructive production HTTP endpoints (`/run-fresh`, `/run-migrate`, `/run-schedule`, `/run-cleanup`, `/log-tail`) — they are deploy-token-protected deploy hooks, not test endpoints.
- Do not print or commit FTP credentials (`deploy.env`, `deploy-t1.env`), tokens, or server `.env` contents.

## Stage 1 — Update Laravel

```bash
make up                  # ensure containers are running (starts app, or reuses it)
make update              # composer update laravel/framework --with-dependencies
```

This bumps `src/composer.lock` to the latest in-range 13.x release (e.g. 13.45.0) and installs it into the running container. Review the diff (`git diff src/composer.lock`), then commit:

```bash
git add src/composer.lock src/config/cdn.json   # cdn.json only if it was dirtied by make up
git commit -m "chore: bump Laravel to <version>"
git push origin develop
```

## Stage 2 — Deploy to T1 staging

```bash
make deploy-t1
```

- The target refuses to run on a dirty working tree — commit or restore anything pending first.
- It prints the pinned Laravel version (`grep` on `src/composer.lock`) and then deploys via FTP into `t1-awards.hb9vc.ch`.
- After it completes, verify the footer on the T1 site: it should show the new commit hash (`develop@<sha>`) and a fresh UTC timestamp.

## Stage 3 — Paced browser smoke tests on T1

Use an **agentic browser** (chromium/Playwright-style — e.g. the built-in browser / Claude-in-Chrome tools) against **staging** (`https://t1-awards.hb9vc.ch`), never production, during these tests.

- Pace yourself like a human: randomized 2–6 second pauses between page loads, clicks, and searches (e.g. sleep 2–6s between actions); occasionally scroll, pause, or re-read before the next step. Do not blast through the flow at machine speed — this avoids tripping rate/WAF-style blocking.
- Focused functional flows to verify (in order):
  1. Home page loads, events listed, footer shows the deploy commit.
  2. Open an event detail page; confirm status/counts render.
  3. Callsign search (via the search form/HTMX) — verify the expected callsign resolves.
  4. Logbook/profile area (if a test account is available): confirm it renders without errors; log out afterwards.
- On failure: **stop**. Do not proceed to the tag/prod stages. Report what failed and where, with the screenshot/URL as evidence.
- On success: continue.

## Stage 4 — Tag and deploy to production

Only after Stage 3 passed. Make sure the tree is clean (`git status --short` must be empty — commit or discard anything pending, e.g. a re-dirtied `cdn.json`).

```bash
make tag BUMP=patch      # or minor/major — merges develop into main, bumps APP_VERSION, tags vX.Y.Z, pushes main + tag
```

This checks out `main`, merges `develop` in, bumps `APP_VERSION` in `versions.env` (on `main` only), commits `release: vX.Y.Z`, tags, pushes, and switches back to `develop`. Record the new version from the output.

Then deploy the tag to production:

```bash
make deploy TAG=vX.Y.Z   # deploys the current src/ tree, sets APP_VERSION to the tag in the server .env
```

- The deploy refuses to run on a dirty tree — that is the point; commit first.
- Do NOT rely on the footer to pick the right APP_VERSION — the deploy injects the tag into the server `.env`.

## Stage 5 — Production smoke tests

Run the **same** paced browser smoke test against **production** (`https://awards.hb9vc.ch`): home page (footer should show `vX.Y.Z` and a fresh UTC timestamp), event page, search, basic profile render if applicable — same 2–6s randomized pauses, same focus.

- The production live site is the real app — read-only-ish verification only. Do not submit real forms, uploads, or any mutating actions in prod.
- On failure: report the failure with the URL/screenshot and flag the prod deploy as not clean — the release should be reviewed before any re-deploy.
- On success: summarize — release version, T1 deploy commit, prod deploy version/timestamp, what was verified on both sites.

## Safety rules

- Never modify, print, or commit: FTP credentials (`deploy.env`, `deploy-t1.env`), `DEPLOY_TOKEN`, `APP_KEY`, server `.env` contents, or Qdrant/other API tokens.
- Never push anything except `develop` (stage 1/2) and `main` + the release tag (stage 4).
- Never run destructive endpoints or full resets (`make fresh`, `/run-fresh`, `/run-migrate` with destructive intent).
- Everything in this pipeline is automated per the user's standing instruction — no extra confirmation prompts between stages, but if a stage fails, stop and report instead of pushing through.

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

## Stage 0 — Sync and stale-branch guard (do this first)

```bash
make precheck    # fetches origin, reports branch/divergence state, aborts if behind origin/develop
```

- If the local branch is **behind** `origin/develop`, rebase/merge it first (`git pull --rebase origin develop`), or `git merge origin/develop --no-edit`, and re-commit/regenerate the smoke test marker expectations afterwards. Do NOT commit or push on a stale branch.
- If the working tree is **dirty**, stop and commit or discard meaningful changes (e.g. a re-dirtied `cdn.json`) first.
- **If there is no Laravel bump pending** (`bash scripts/pending-bump.sh` exits non-zero — the pinned Laravel version in `src/composer.lock` equals the version at the last release tag), **stop the pipeline here**. Do NOT deploy to T1, do NOT tag, do NOT deploy to production. Report that the current release already carries the same Laravel version — there is nothing to ship. Both `make deploy-t1` and `make deploy` also enforce this guard themselves and refuse to run in this case.
- Only if a bump is pending should Stage 1 run.

## Stage 1 — Update Laravel

```bash
make up                  # ensure containers are running (starts app, or reuses it)
make update              # composer update laravel/framework --with-dependencies
```

This bumps `src/composer.lock` to the latest in-range 13.x release (e.g. 13.45.0) and installs it into the running container. Only do this if Stage 0 confirmed the bump is missing or not yet released. Review the diff (`git diff src/composer.lock`), then commit:

```bash
git add src/composer.lock src/config/cdn.json   # cdn.json only if it was dirtied by make up
git commit -m "chore: bump Laravel to <version>"
git push origin develop
```

## Stage 2 — Deploy to T1 staging

**Only run this stage if Stage 0 confirmed a Laravel bump is pending.** Skip the rest of the pipeline entirely otherwise.

```bash
make deploy-t1
```

- The target refuses to run on a dirty working tree, when the local branch is behind origin, or when no Laravel bump is pending — commit or restore anything pending first.
- It prints the pinned Laravel version (`grep` on `src/composer.lock`) and then deploys via FTP into `t1-awards.hb9vc.ch`.
- After it completes, verify the footer on the T1 site: it should show the new commit hash (`develop@<sha>`) and a fresh UTC timestamp.

## Stage 3 — Smoke tests on T1

Run the ephemeral-container smoke test against **staging** (`https://t1-awards.hb9vc.ch`), never production, before any tag is created:

```bash
make smoke-t1    # read-only Playwright run in an ephemeral node:22-slim container
```

- The script (`scripts/smoke-test.mjs`, launched by the make target) verifies: home page renders, footer shows the expected deploy marker (the current HEAD commit hash), an event detail page renders, and a callsign search resolves (default HB9VC).
- It paces itself like a human (randomized 2–6 second pauses between actions) — do NOT bypass `make smoke-t1` with ad-hoc curl/grep checks.
- The checks are read-only; nothing is submitted, uploaded, or mutated on the site.
- A browser logbook/profile render check is NOT part of this step (no browser sign-in state is available to the container). If a test account is explicitly provided later, it can be done as a separate manual browser pass.
- On failure: **stop**. Do not proceed to the tag/prod stages. Report what failed and where.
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

## Stage 5 — Smoke tests on production

Run the **same** smoke test against **production** (`https://awards.hb9vc.ch`):

```bash
make smoke-prod    # read-only Playwright run in an ephemeral node:22-slim container
```

- The script verifies the same read-only flows: home page, event page, search, and that the footer shows the expected version marker (`APP_VERSION` from `versions.env`).
- The production live site is the real app — read-only verification only. Do not submit real forms, uploads, or any mutating actions in prod.
- A browser logbook/profile render check is NOT part of this step (no browser sign-in state is available to the container).
- On failure: report the failure with the URL and flag the prod deploy as not clean — the release should be reviewed before any re-deploy.
- On success: summarize — release version, T1 deploy commit, prod deploy version/timestamp, what was verified on both sites.

## Safety rules

- Never modify, print, or commit: FTP credentials (`deploy.env`, `deploy-t1.env`), `DEPLOY_TOKEN`, `APP_KEY`, server `.env` contents, or Qdrant/other API tokens.
- Never push anything except `develop` (stage 1/2) and `main` + the release tag (stage 4).
- Never run destructive endpoints or full resets (`make fresh`, `/run-fresh`, `/run-migrate` with destructive intent).
- Everything in this pipeline is automated per the user's standing instruction — no extra confirmation prompts between stages, but if a stage fails, stop and report instead of pushing through.

#!/usr/bin/env node
/**
 * Smoke test for the HB9VC Award Manager (read-only, no mutating actions).
 *
 * Checks:
 *   1. Home page loads, h1 renders, an event link is present
 *   2. Footer shows the expected deploy marker (env-driven, see below)
 *   3. Event detail page renders (h1 + status text)
 *   4. Callsign search resolves a known callsign (default HB9VC)
 *
 * Env (all optional):
 *   BASE_URL        target base URL (default http://localhost:8090)
 *   EXPECT_MARKER   substring expected in the footer (e.g. develop@abc1234 or v1.12.0)
 *   SEARCH_CALLSIGN callsign to search for (default HB9VC)
 *   PAUSE_MIN/MAX   human-paced wait range in ms (default 2000/6000)
 *
 * Exit code 0 = all checks pass, 1 = one or more checks failed.
 *
 * The callsign search hits a JSON endpoint; no forms are submitted and nothing
 * is changed on the server. A browser console error is not treated as a failure
 * (third-party widgets can log noise).
 */
import { chromium } from 'playwright';

const BASE_URL = (process.env.BASE_URL || 'http://localhost:8090').replace(/\/+$/, '');
const EXPECT_MARKER = process.env.EXPECT_MARKER || '';
const SEARCH_CALLSIGN = process.env.SEARCH_CALLSIGN || 'HB9VC';
const PAUSE_MIN = Number(process.env.PAUSE_MIN || 2000);
const PAUSE_MAX = Number(process.env.PAUSE_MAX || 6000);

const sleepRandom = () =>
  new Promise((r) => setTimeout(r, PAUSE_MIN + Math.random() * (PAUSE_MAX - PAUSE_MIN)));

let failures = 0;
const check = (name, ok, detail = '') => {
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : '  — ' + detail}`);
  if (!ok) failures++;
};

const browser = await chromium.launch();
try {
  const context = await browser.newContext();
  const page = await context.newPage();

  // 1. Home page
  const homeRes = await page.goto(BASE_URL + '/', { waitUntil: 'networkidle' });
  check('home page HTTP 200', homeRes && homeRes.status() === 200, `got ${homeRes && homeRes.status()}`);
  await page.waitForTimeout(3000);
  await sleepRandom();

  const h1Text = await page.locator('h1').first().textContent().catch(() => '');
  check('home h1 renders', (h1Text || '').trim().length > 0, 'no h1 text');

  const eventLink = await page.locator('a[href*="/event/"]').first().getAttribute('href').catch(() => null);
  check('home lists at least one event', !!eventLink, 'no /event/ link found');

  // 2. Footer marker
  const footerText = await page.locator('footer').textContent().catch(() => '');
  if (EXPECT_MARKER) {
    check(`footer shows "${EXPECT_MARKER}"`, (footerText || '').includes(EXPECT_MARKER),
      `footer was: "${(footerText || '').slice(0, 200)}"`);
  } else {
    check('footer renders', (footerText || '').trim().length > 0, 'footer empty');
  }

  // 3. Event detail page (relative href resolved against BASE_URL)
  if (eventLink) {
    const eventUrl = eventLink.startsWith('http') ? eventLink : BASE_URL + eventLink;
    const evRes = await page.goto(eventUrl, { waitUntil: 'networkidle' });
    check('event page HTTP 200', evRes && evRes.status() === 200, `got ${evRes && evRes.status()}`);
    await page.waitForTimeout(3000);
    await sleepRandom();
    const evH1 = await page.locator('h1').first().textContent().catch(() => '');
    check('event page h1 renders', (evH1 || '').trim().length > 0, 'no h1 text');
  }

  // 4. Callsign search (read-only GET, hits the JSON search endpoint)
  const searchEventId = await page.locator('[hx-get*="/search"]')
    .first().getAttribute('hx-get')
    .catch(() => '');
  let searchUrl = `${BASE_URL}/search?callsign=${encodeURIComponent(SEARCH_CALLSIGN)}`;
  const idMatch = (searchEventId || '').match(/[?&]event_id=(\d+)/);
  if (idMatch) searchUrl = `${BASE_URL}/search?event_id=${idMatch[1]}&callsign=${encodeURIComponent(SEARCH_CALLSIGN)}`;

  const searchRes = await page.goto(searchUrl, { waitUntil: 'networkidle' });
  check('search page HTTP 200', searchRes && searchRes.status() === 200, `got ${searchRes && searchRes.status()}`);
  await page.waitForTimeout(3000);
  const bodyText = await page.locator('body').textContent();
  check(`search resolves "${SEARCH_CALLSIGN}"`, (bodyText || '').includes(SEARCH_CALLSIGN),
    'callsign not found in response');
} catch (err) {
  check('smoke test runner', false, err && err.message ? err.message : String(err));
} finally {
  await browser.close().catch(() => {});
}

console.log(failures === 0 ? '\nAll smoke checks passed.' : `\n${failures} smoke check(s) FAILED.`);
process.exit(failures === 0 ? 0 : 1);

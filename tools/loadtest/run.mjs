/*
 * Load test, step 2: every candidate in candidates.json sits the quiz at the
 * same time, through the real API, like a browser: security cookie, sign in,
 * start, answer each question after a short "reading" pause (sometimes
 * changing an answer), then submit (a few never do). Every request is timed;
 * a report follows at the end.
 *
 *   node tools/loadtest/run.mjs
 *
 * Settings (environment variables):
 *   BASE   the backend, default http://localhost:8000 (on a server: the site's address)
 *   SITE   the site the requests claim to come from, default http://localhost:3000
 *   RAMP   seconds over which candidates arrive, default 10
 *   THINK  seconds between answers, "min-max", default 1-4
 */
import { readFileSync } from 'node:fs';
import { performance } from 'node:perf_hooks';

const BASE = process.env.BASE ?? 'http://localhost:8000';
const SITE = process.env.SITE ?? 'http://localhost:3000';
const RAMP = Number(process.env.RAMP ?? 10);
const [THINK_MIN, THINK_MAX] = (process.env.THINK ?? '1-4').split('-').map(Number);
const SUBMIT_SHARE = 0.9;
const TIMEOUT_MS = 60_000;

const { code, candidates } = JSON.parse(readFileSync(new URL('./candidates.json', import.meta.url)));

const results = []; // { type, ms, status, error, end }
let inFlight = 0;
let peakInFlight = 0;
const t0 = performance.now();
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const pick = (items) => items[Math.floor(Math.random() * items.length)];

/** One browser: its own cookies, the XSRF header from its cookie. */
function browser() {
  const cookies = new Map();
  return async function request(type, method, path, body) {
    const headers = {
      Accept: 'application/json',
      Origin: SITE,
      Referer: `${SITE}/quiz`,
      Cookie: [...cookies].map(([k, v]) => `${k}=${v}`).join('; '),
    };
    if (cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'));
    if (body !== undefined) headers['Content-Type'] = 'application/json';

    inFlight++;
    peakInFlight = Math.max(peakInFlight, inFlight);
    const start = performance.now();
    let status = 0;
    let data = null;
    let error = null;
    try {
      const response = await fetch(BASE + path, {
        method,
        headers,
        body: body === undefined ? undefined : JSON.stringify(body),
        signal: AbortSignal.timeout(TIMEOUT_MS),
      });
      status = response.status;
      for (const line of response.headers.getSetCookie()) {
        const [pair] = line.split(';');
        const at = pair.indexOf('=');
        cookies.set(pair.slice(0, at).trim(), pair.slice(at + 1).trim());
      }
      const text = await response.text();
      try {
        data = text ? JSON.parse(text) : null;
      } catch {
        data = null;
      }
      if (status >= 400) error = `${status} ${(data?.message ?? text).toString().slice(0, 120)}`;
    } catch (e) {
      error = `network: ${e.name === 'TimeoutError' ? `no answer within ${TIMEOUT_MS / 1000}s` : e.message}`;
    } finally {
      inFlight--;
    }
    const end = performance.now();
    results.push({ type, ms: end - start, status, error, end: end - t0 });
    return { status, data, error };
  };
}

/** One candidate sitting the quiz. */
async function candidate(email) {
  await sleep(Math.random() * RAMP * 1000);
  const request = browser();

  await request('security cookie', 'GET', '/sanctum/csrf-cookie');
  const signIn = await request('sign in', 'POST', '/api/v1/candidate/sign-in', { email, code: code.toLowerCase() });
  if (signIn.error) return 'could not sign in';

  const started = await request('start', 'POST', '/api/v1/candidate/attempt', {});
  if (started.error) return 'could not start';

  for (const question of started.data.data.questions) {
    await sleep((THINK_MIN + Math.random() * (THINK_MAX - THINK_MIN)) * 1000);
    let change = 1;
    if (Math.random() < 0.1) {
      await request('answer', 'PUT', `/api/v1/candidate/attempt/answers/${question.position}`, {
        answer: pick(question.options).key,
        change_number: change++,
      });
    }
    await request('answer', 'PUT', `/api/v1/candidate/attempt/answers/${question.position}`, {
      answer: pick(question.options).key,
      change_number: change,
    });
  }

  if (Math.random() > SUBMIT_SHARE) return 'left without submitting';
  const submitted = await request('submit', 'POST', '/api/v1/candidate/attempt/submit', {});
  return submitted.error ? 'could not submit' : 'submitted';
}

const percentile = (sorted, p) => (sorted.length ? sorted[Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length))] : 0);
const ms = (n) => (n >= 1000 ? `${(n / 1000).toFixed(1)} s` : `${Math.round(n)} ms`);

console.log(`${candidates.length} candidates arriving over ${RAMP}s, ${THINK_MIN}-${THINK_MAX}s between answers, against ${BASE}\n`);
const outcomes = await Promise.all(candidates.map(candidate));
const wall = (performance.now() - t0) / 1000;

// Report
const tally = outcomes.reduce((acc, o) => ({ ...acc, [o]: (acc[o] ?? 0) + 1 }), {});
console.log('Candidates:', Object.entries(tally).map(([k, v]) => `${v} ${k}`).join(', '));
console.log(`Requests: ${results.length} in ${wall.toFixed(1)} s (${(results.length / wall).toFixed(1)} per second on average)`);
const perSecond = results.reduce((acc, r) => acc.set(Math.floor(r.end / 1000), (acc.get(Math.floor(r.end / 1000)) ?? 0) + 1), new Map());
console.log(`Busiest second: ${Math.max(...perSecond.values())} requests; most waiting at once: ${peakInFlight}\n`);

console.log('Step               count  errors   typical   95% within   slowest');
for (const type of ['security cookie', 'sign in', 'start', 'answer', 'submit']) {
  const rows = results.filter((r) => r.type === type);
  if (!rows.length) continue;
  const times = rows.map((r) => r.ms).sort((a, b) => a - b);
  const errors = rows.filter((r) => r.error).length;
  console.log(
    `${type.padEnd(17)} ${String(rows.length).padStart(6)} ${String(errors).padStart(7)} ${ms(percentile(times, 50)).padStart(9)} ${ms(percentile(times, 95)).padStart(12)} ${ms(times.at(-1)).padStart(9)}`,
  );
}

const errorKinds = results.filter((r) => r.error).reduce((acc, r) => acc.set(`${r.type}: ${r.error}`, (acc.get(`${r.type}: ${r.error}`) ?? 0) + 1), new Map());
if (errorKinds.size) {
  console.log('\nErrors:');
  for (const [kind, count] of [...errorKinds].sort((a, b) => b[1] - a[1])) console.log(`  ${count} x ${kind}`);
} else {
  console.log('\nNo errors.');
}

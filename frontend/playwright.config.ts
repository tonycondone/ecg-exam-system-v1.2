import { defineConfig } from '@playwright/test';

/**
 * Browser smoke run. Vitest covers the units; this covers "the app actually
 * boots and these routes render", which nothing else does.
 *
 * The specs stub `/api/v1/*` because the local MySQL rejects the credentials in
 * `backend/.env`, so the dev API cannot authenticate. That is enough for these
 * routes — none of them needs real data. Uses the installed Chrome rather than
 * downloading a browser: `npm run smoke` works without `playwright install`.
 */
export default defineConfig({
  testDir: './e2e',
  // Vitest also collects *.spec.ts, so these use their own suffix.
  testMatch: '**/*.smoke.ts',
  fullyParallel: true,
  reporter: 'list',
  use: {
    baseURL: 'http://localhost:3000',
    channel: 'chrome',
    trace: 'retain-on-failure',
  },
  webServer: {
    command: 'npm run dev',
    url: 'http://localhost:3000',
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
  },
});

import { defineConfig } from '@playwright/test';

/**
 * Browser smoke run. Vitest covers the units; this covers "the app actually
 * boots and these routes render", which nothing else does.
 *
 * `app.smoke.ts` stubs `/api/v1/*`: those routes need no real data. The
 * sign-in spec (`auth.smoke.ts`) cannot stub anything, so both dev servers are
 * started here: Vite on :3000 and Laravel on :8000. It signs in with the
 * accounts `php artisan user:create-test-users` creates in `backend/.env`'s
 * database, so that database must be migrated. Uses the installed Chrome rather
 * than downloading a browser: `npm run smoke` works without `playwright install`.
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
  webServer: [
    {
      command: 'php artisan serve --host=127.0.0.1 --port=8000',
      cwd: '../backend',
      url: 'http://127.0.0.1:8000/up',
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
    {
      command: 'npm run dev',
      url: 'http://localhost:3000',
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
  ],
});

import { expect, test, type Page } from '@playwright/test';

/**
 * The dev API is unauthenticated in this environment (the local MySQL rejects
 * the credentials in backend/.env), so every API call is answered here. None of
 * these routes needs real data to prove it mounted.
 */
const SESSION_USER = {
  id: 1,
  name: 'IT Administrator',
  email: 'it-admin@ecg-exam.local',
  staff_id: null,
  role: 'superadmin',
  status: 'active',
  locked_at: null,
  failed_login_attempts: 0,
  must_change_password: false,
  two_factor_enabled: false,
  account_status: 'active',
  directorate_id: null,
  directorate: null,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

/** The shape `pages/admin/AdminDashboardPage.tsx` dereferences. */
const ADMIN_DASHBOARD = {
  days: 7,
  totals: { total: 0, active: 0, pending: 0, locked: 0 },
  sign_ins: { signed_in: 0, total: 0, change_from_yesterday: 0 },
  series: [],
  setup: { finished: 0, in_progress: 0, not_started: 0 },
  locked_users: [],
  recent_activity: [],
};

async function stubApi(page: Page) {
  const handler = (route: Parameters<Parameters<Page['route']>[1]>[0]) => {
    const path = new URL(route.request().url()).pathname;
    const data = path === '/api/v1/me' ? SESSION_USER : path.endsWith('/admin/dashboard') ? ADMIN_DASHBOARD : [];
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data, meta: { total: 0 } }),
    });
  };
  // One glob per path depth; a single "**" segment pattern does not match a
  // nested path such as /api/v1/admin/dashboard.
  await page.route('**/api/v1/*', handler);
  await page.route('**/api/v1/*/*', handler);
  await page.route('**/api/v1/*/*/*', handler);
}

/** Fails the test on an uncaught page error or a console error. */
function watchForErrors(page: Page) {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(`console: ${message.text()}`);
  });
  return errors;
}

test.describe('app shell', () => {
  test.beforeEach(async ({ page }) => {
    await stubApi(page);
  });

  test('dashboard boots inside the signed-in shell', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto('/dashboard');

    // The console dashboard is sectioned with h2s, so there is no h1 to assert on.
    await expect(page.getByRole('heading', { name: 'Sign-in activity' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Dashboard' }).first()).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('question bank list renders', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto('/questions');

    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('SakaniUI trial renders without restyling the rest of the app', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto('/design-trial');

    await expect(page.getByRole('heading', { name: 'Question bank overview' })).toBeVisible();
    await expect(page.getByText('Coverage by subject')).toBeVisible();

    // The trial imports @sakaniui/react's stylesheet, which sets the document
    // font globally. ECG screens must stay on Poppins after visiting it.
    await expect(page.locator('body')).toHaveCSS('font-family', /Poppins/);
    await page.goto('/dashboard');
    await expect(page.locator('body')).toHaveCSS('font-family', /Poppins/);

    expect(errors).toEqual([]);
  });
});

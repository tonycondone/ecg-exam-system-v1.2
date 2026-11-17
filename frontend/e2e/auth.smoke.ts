import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/**
 * Real sign-in smoke test: unlike `app.smoke.ts`, nothing is stubbed.
 *
 * It signs in with the accounts `php artisan user:create-test-users` creates
 * (`test-<role>@ecg-exam.local`, password `password`) using the Laravel server
 * that `playwright.config.ts` starts. Those accounts start without an
 * authenticator, so the test resets 2FA through artisan, enrols on the real
 * setup screen, reads the manual key from the page and computes the current
 * TOTP code itself. That keeps the run repeatable without a stored secret or
 * an extra dependency.
 *
 * One shared dev database is a prerequisite: `backend/.env` must point at a
 * migrated database (SQLite by default), and PHP must be on PATH.
 */
const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../backend');
const PASSWORD = 'password';

const ROLES = [
  {
    role: 'superadmin',
    email: 'test-superadmin@ecg-exam.local',
    landing: '/dashboard',
    heading: 'Sign-in activity',
  },
  {
    role: 'moderator',
    email: 'test-moderator@ecg-exam.local',
    landing: '/dashboard',
    heading: 'Welcome back, Test Exam Moderator',
  },
  {
    role: 'examiner',
    email: 'test-examiner@ecg-exam.local',
    landing: '/dashboard',
    heading: 'Welcome back, Test Examiner',
  },
  {
    role: 'invigilator',
    email: 'test-invigilator@ecg-exam.local',
    landing: '/exam-lab/open',
    heading: 'Exam lab',
  },
] as const;

// The setup below resets every test account's 2FA. Run these one at a time so
// a parallel worker cannot reset a secret while another sign-in is using it.
test.describe.configure({ mode: 'serial' });

function artisan(...args: string[]): string {
  return execFileSync('php', ['artisan', ...args, '--no-interaction'], {
    cwd: BACKEND_DIR,
    encoding: 'utf8',
  });
}

const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

/** Decodes an RFC 4648 base32 key (the format authenticator apps accept). */
function decodeBase32(secret: string): Buffer {
  const clean = secret.replace(/[\s-]/g, '').toUpperCase();
  const bytes: number[] = [];
  let bits = 0;
  let value = 0;

  for (const char of clean) {
    const index = BASE32_ALPHABET.indexOf(char);
    if (index === -1) throw new Error(`Not a base32 character: ${char}`);
    value = (value << 5) | index;
    bits += 5;
    if (bits >= 8) {
      bytes.push((value >>> (bits - 8)) & 0xff);
      bits -= 8;
    }
  }

  return Buffer.from(bytes);
}

/** RFC 6238 TOTP: the same 6-digit SHA-1 / 30 s code the authenticator app shows. */
function totp(secret: string, at = Date.now()): string {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(at / 30_000)));
  const digest = createHmac('sha1', decodeBase32(secret)).update(counter).digest();
  const offset = digest[digest.length - 1] & 0x0f;
  const binary = digest.readUInt32BE(offset) & 0x7fffffff;

  return String(binary % 1_000_000).padStart(6, '0');
}

/** Fills the six-box code field the way a pasted/autofilled code arrives. */
async function enterCode(page: Page, code: string) {
  await page.getByRole('group', { name: '6-digit code' }).locator('input').first().fill(code);
}

/** Reads the manual setup key shown under the QR code. */
async function readSetupSecret(page: Page): Promise<string> {
  const secret = await page.locator('.secret b').textContent();
  if (!secret) throw new Error('The setup screen did not render a manual key.');

  return secret.replace(/\s+/g, '');
}

async function signInWithTestLogin(page: Page, email: string, landing: string, heading: string) {
  await page.goto('/login');
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(PASSWORD);
  await page.getByRole('button', { name: 'Log in' }).click();

  // The password step only issues a challenge; the session starts after 2FA.
  await expect(page.getByRole('heading', { name: 'Secure your account' })).toBeVisible();
  await expect(page.locator('.secret b')).toBeVisible();
  const secret = await readSetupSecret(page);

  await enterCode(page, totp(secret));
  const link = page.getByRole('button', { name: 'Link and continue' });
  await expect(link).toBeEnabled();
  await link.click();

  await expect(page.getByRole('heading', { name: "You're verified" })).toBeVisible();
  await page.getByRole('button', { name: 'Continue' }).click();

  await expect(page).toHaveURL(new RegExp(`${landing.replace(/\//g, '\\/')}$`));
  await expect(page.getByRole('heading', { name: heading })).toBeVisible();

  // The Sanctum cookie session, not just in-memory state, keeps the user in.
  await page.reload();
  await expect(page.getByRole('heading', { name: heading })).toBeVisible();
}

test.beforeAll(() => {
  artisan('user:create-test-users');
  for (const { email } of ROLES) artisan('user:reset-2fa', email);
});

for (const { role, email, landing, heading } of ROLES) {
  test(`signs in as the artisan ${role} test login`, async ({ page }) => {
    await signInWithTestLogin(page, email, landing, heading);
  });
}

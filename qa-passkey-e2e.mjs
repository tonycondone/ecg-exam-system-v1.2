/**
 * End-to-end: enrol a passkey on the seeded admin via a CDP virtual
 * authenticator, prove the app does NOT bounce back to /login, then log in
 * again and prove the verify card offers passkeys without demanding a code.
 */
export default async function run(page, ui) {
  const out = { steps: [] };

  const client = await page.context().newCDPSession(page);
  await client.send('WebAuthn.enable');
  const { authenticatorId } = await client.send('WebAuthn.addVirtualAuthenticator', {
    options: {
      protocol: 'ctap2',
      transport: 'internal',
      hasResidentKey: true,
      hasUserVerification: true,
      isUserVerified: true,
      automaticPresenceSimulation: true,
    },
  });
  out.steps.push('virtual authenticator ready');

  async function fillAndSubmitLogin() {
    await page.waitForSelector('input[type="email"]', { timeout: 15000 });
    await page.waitForTimeout(300);
    const s = await ui.snapshot();
    const boxes = [...s.matchAll(/@(e\d+) textbox(?: "([^"]*)")?/g)].map((m) => ({
      ref: m[1],
      label: m[2] ?? '',
    }));
    const btn = s.match(/@(e\d+) button "([^"]*(?:[Ss]ign|[Ll]og)[^"]*)"/);
    if (boxes.length < 2 || !btn) throw new Error('login form not found:\n' + s.slice(0, 800));
    const emailBox = boxes.find((b) => /mail/i.test(b.label)) ?? boxes[0];
    const passBox = boxes.find((b) => b.ref !== emailBox.ref);
    await ui.fill(emailBox.ref, 'it-admin@ecg-exam.local');
    await ui.fill(passBox.ref, 'password');
    await ui.click(btn[1]);
  }

  // ---- First login: enrol a passkey from the setup card -----------------
  await fillAndSubmitLogin();
  await page.waitForFunction(() => /Secure your account/.test(document.body.innerText), {
    timeout: 15000,
  });
  out.steps.push('first-time setup card shown');

  {
    const s = await ui.snapshot();
    const ref = s.match(/@(e\d+) button "Set up with QR code"/)?.[1];
    if (!ref) return { error: 'no "Set up with QR code" button', snapshot: s.slice(0, 1500) };
    await ui.click(ref);
  }

  await page.waitForFunction(() => /You're verified/.test(document.body.innerText), {
    timeout: 25000,
  });
  out.steps.push('passkey enrolment verified (session established)');

  // The countdown then navigates; BEFORE the fix this landed on /login.
  await page.waitForFunction(() => !/You're verified/.test(document.body.innerText), {
    timeout: 25000,
  });
  await page.waitForTimeout(1000);
  out.afterFirstSignIn = page.url();
  out.bouncedToLogin = new URL(page.url()).pathname.startsWith('/login');

  // ---- Second login: verify card must offer passkeys, no code entry -----
  await page.goto('http://localhost:3000/login');
  await fillAndSubmitLogin();
  await page.waitForFunction(() => /Verify it's you/.test(document.body.innerText), {
    timeout: 15000,
  });
  await page.waitForTimeout(400);

  const bodyText = await page.locator('body').innerText();
  out.secondLogin = {
    qrButton: await page.getByRole('button', { name: 'Sign in with QR code' }).count(),
    deviceButton: await page.getByRole('button', { name: 'Use this device' }).count(),
    codeDigitInputs: await page.getByLabel('Digit 1 of 6').count(),
    verifyCodeButton: await page.getByRole('button', { name: /verify code/i }).count(),
    lead: bodyText.match(/Use your passkey[^\n]*/)?.[0] ?? null,
  };

  await client.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId });
  return out;
}

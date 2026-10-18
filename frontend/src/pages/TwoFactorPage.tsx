import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { fetchTwoFactorSetup } from '@/api/auth';
import type { TwoFactorSetup } from '@/api/auth';
import {
  createCredential,
  finishPasskeySetup,
  getAssertion,
  isWebAuthnAvailable,
  startLoginPasskey,
  startPasskeySetup,
  verifyLoginPasskey,
} from '@/api/passkey';
import { AuthCard, BackToLogin, HelpRow } from '@/components/AuthCard';
import { CodeInput } from '@/components/CodeInput';
import type { ApiError, User } from '@/types';

export interface TwoFactorLocationState {
  challengeToken: string;
  setupRequired: boolean;
  /** True when the account already has a passkey, so offer it instead of the code. */
  passkeyAvailable?: boolean;
  from?: { pathname: string };
}

type Step =
  | { kind: 'enter' }
  | { kind: 'failed'; attemptsLeft: number }
  | { kind: 'stopped'; title: string; message: string; locked: boolean }
  | { kind: 'verified'; user: User };

/** Groups a base32 key in fours so it is easier to type into the app. */
function formatSecret(secret: string) {
  return secret.replace(/(.{4})/g, '$1 ').trim();
}

/**
 * Second sign-in step (every account). First time: link Microsoft
 * Authenticator by scanning the QR code. Every time: enter the current
 * 6-digit code. The session is only created once the code is verified.
 */
export function TwoFactorPage() {
  const { verifyTwoFactor } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const state = location.state as TwoFactorLocationState | null;

  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [codeError, setCodeError] = useState<string | null>(null);
  const [step, setStep] = useState<Step>({ kind: 'enter' });
  const [setup, setSetup] = useState<TwoFactorSetup | null>(null);
  const [setupError, setSetupError] = useState<string | null>(null);

  const challengeToken = state?.challengeToken;
  const setupRequired = state?.setupRequired ?? false;
  const passkeyAvailable = state?.passkeyAvailable ?? false;

  const [passkeyBusy, setPasskeyBusy] = useState(false);
  const [passkeyError, setPasskeyError] = useState<string | null>(null);

  /** Sign in with an existing passkey instead of typing a code. */
  const onUsePasskey = async () => {
    setPasskeyBusy(true);
    setPasskeyError(null);
    try {
      const options = await startLoginPasskey(challengeToken!);
      const assertion = await getAssertion(options.public_key);
      const user = await verifyLoginPasskey(options.challenge_token, assertion);
      setStep({ kind: 'verified', user });
    } catch (error) {
      const err = error as ApiError;
      if (err.status === 423) {
        setStep({ kind: 'stopped', title: 'Account locked', message: err.message, locked: true });
      } else {
        setPasskeyError(err.message || 'That passkey could not be used. Try your authenticator app instead.');
      }
    } finally {
      setPasskeyBusy(false);
    }
  };

  /** Enrol a new passkey at first sign-in, then continue. */
  const onSetupPasskey = async () => {
    setPasskeyBusy(true);
    setPasskeyError(null);
    try {
      const options = await startPasskeySetup(challengeToken!);
      const created = await createCredential(options.public_key);
      const user = await finishPasskeySetup(options.challenge_token, created);
      setStep({ kind: 'verified', user });
    } catch (error) {
      const err = error as ApiError;
      setPasskeyError(err.message || 'That passkey could not be set up. Try the authenticator app instead.');
    } finally {
      setPasskeyBusy(false);
    }
  };

  useEffect(() => {
    if (!challengeToken || !setupRequired) return;
    let isMounted = true;
    fetchTwoFactorSetup(challengeToken)
      .then((data) => {
        if (isMounted) setSetup(data);
      })
      .catch((error: ApiError) => {
        if (isMounted) setSetupError(error.message || 'Could not start authenticator setup.');
      });
    return () => {
      isMounted = false;
    };
  }, [challengeToken, setupRequired]);

  // Reached without going through the password step (e.g. page refresh).
  if (!challengeToken) {
    return <Navigate to="/login" replace />;
  }

  const continueTo = (user: User) =>
    user.must_change_password ? '/change-password' : (state?.from?.pathname ?? '/dashboard');

  const onSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!/^\d{6}$/.test(code)) {
      setCodeError('Enter the 6-digit code from your authenticator app.');
      return;
    }
    setBusy(true);
    setCodeError(null);
    try {
      const user = await verifyTwoFactor(challengeToken, code);
      setStep({ kind: 'verified', user });
    } catch (error) {
      const err = error as ApiError;
      if (err.status === 422 && err.errors?.code?.[0]) {
        if (setupRequired) {
          // During setup, stay on the QR code so it can be rescanned.
          setCodeError(err.errors.code[0]);
        } else {
          setStep({ kind: 'failed', attemptsLeft: err.attemptsLeft ?? 0 });
        }
      } else if (err.status === 423) {
        setStep({ kind: 'stopped', title: 'Account locked', message: err.message, locked: true });
      } else {
        setStep({
          kind: 'stopped',
          title: 'Sign-in timed out',
          message: err.message || 'Your sign-in session expired. Log in again.',
          locked: false,
        });
      }
    } finally {
      setBusy(false);
      setCode('');
    }
  };

  if (step.kind === 'verified') {
    return <Verified onContinue={() => navigate(continueTo(step.user), { replace: true })} />;
  }

  if (step.kind === 'stopped') {
    return (
      <AuthCard icon={step.locked ? 'lock' : 'clock'} tone="bad" title={step.title} lead={step.message}>
        <BackToLogin />
      </AuthCard>
    );
  }

  if (step.kind === 'failed') {
    return (
      <AuthCard
        icon="x"
        tone="bad"
        title="Code not accepted"
        lead="The code was wrong or had expired. Enter the newest code from Microsoft Authenticator."
      >
        <p className="notice" role="alert">
          {step.attemptsLeft} {step.attemptsLeft === 1 ? 'attempt' : 'attempts'} left before your
          account locks
        </p>
        <button type="button" className="btn block" onClick={() => setStep({ kind: 'enter' })}>
          Try again
        </button>
        <HelpRow />
        <BackToLogin />
      </AuthCard>
    );
  }

  if (setupRequired) {
    return (
      <AuthCard
        icon="lock"
        title="Secure your account"
        lead="Add a passkey to sign in with your face, fingerprint or device PIN - or link an authenticator app instead."
        onSubmit={onSubmit}
      >
        {isWebAuthnAvailable() && (
          <>
            <button
              type="button"
              className="btn block"
              onClick={onSetupPasskey}
              disabled={passkeyBusy}
            >
              {passkeyBusy ? 'Waiting for your device...' : 'Set up a passkey'}
            </button>
            {passkeyError && (
              <p className="error-text" role="alert" style={{ marginBottom: 18 }}>
                {passkeyError}
              </p>
            )}
            <p className="under" style={{ marginBottom: 22 }}>
              Or use an authenticator app
            </p>
          </>
        )}
        <p className="label">Scan this code in Microsoft Authenticator</p>
        <div className="qr">
          {setup ? (
            <img
              src={setup.qr_code}
              alt="QR code to add this account to your authenticator app"
              width={176}
              height={176}
            />
          ) : (
            <span className="muted">{setupError ?? 'Loading...'}</span>
          )}
        </div>
        {setup && (
          <p className="secret">
            Can&apos;t scan it? Enter this key by hand: <b>{formatSecret(setup.secret)}</b>
          </p>
        )}
        <span className="label" id="code-label">
          Then enter the 6-digit code the app shows
        </span>
        <CodeInput value={code} onChange={setCode} autoFocus={false} invalid={!!codeError} />
        {codeError && (
          <p className="error-text" role="alert">
            {codeError}
          </p>
        )}
        <div style={{ height: 22 }} />
        <button type="submit" className="btn block" disabled={busy || !setup || code.length !== 6}>
          {busy ? 'Checking...' : 'Link and continue'}
        </button>
        <BackToLogin />
      </AuthCard>
    );
  }

  const canUsePasskey = passkeyAvailable && isWebAuthnAvailable();

  return (
    <AuthCard
      icon="lock"
      title="Verify it's you"
      lead={
        canUsePasskey
          ? 'Use your passkey to continue, or enter the 6-digit code from your authenticator app.'
          : "Open Microsoft Authenticator and enter the 6-digit code shown for ECG Exam System."
      }
      onSubmit={onSubmit}
    >
      {canUsePasskey && (
        <>
          <button
            type="button"
            className="btn block"
            onClick={onUsePasskey}
            disabled={passkeyBusy}
          >
            {passkeyBusy ? 'Waiting for your device...' : 'Use your passkey'}
          </button>
          {passkeyError && (
            <p className="error-text" role="alert" style={{ marginBottom: 18 }}>
              {passkeyError}
            </p>
          )}
          <p className="under" style={{ marginBottom: 18 }}>
            Or enter your code
          </p>
        </>
      )}
      <CodeInput value={code} onChange={setCode} invalid={!!codeError} />
      {codeError ? (
        <p className="error-text" role="alert" style={{ marginBottom: 22 }}>
          {codeError}
        </p>
      ) : (
        <p className="under">The code in the app changes every 30 seconds.</p>
      )}
      <button type="submit" className="btn block" disabled={busy || code.length !== 6}>
        {busy ? 'Checking...' : 'Verify code'}
      </button>
      <HelpRow />
      <BackToLogin />
    </AuthCard>
  );
}

/** Shown after a correct code; continues on its own after a short pause. */
function Verified({ onContinue }: { onContinue: () => void }) {
  const [seconds, setSeconds] = useState(5);

  useEffect(() => {
    if (seconds <= 0) {
      onContinue();
      return;
    }
    const timer = setTimeout(() => setSeconds(seconds - 1), 1000);
    return () => clearTimeout(timer);
  }, [seconds, onContinue]);

  return (
    <AuthCard
      icon="check"
      tone="ok"
      title="You're verified"
      lead="Your code was accepted and you're signed in to ECG Exam System."
    >
      <button type="button" className="btn block" onClick={onContinue}>
        Continue
      </button>
      <p className="under center" style={{ marginBottom: 0 }}>
        Continuing automatically in {seconds} seconds
      </p>
    </AuthCard>
  );
}

export default TwoFactorPage;

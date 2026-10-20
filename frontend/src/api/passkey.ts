import apiClient from './client';
import type { ApiSuccessResponse, User } from '@/types';

/**
 * Passkeys (WebAuthn) as the second sign-in factor, replacing the 6-digit
 * authenticator code. The server sends PublicKeyCredential options (with
 * base64url-encoded binary fields); the browser talks to the platform
 * authenticator (Windows Hello, Touch ID, Android biometrics, a security
 * key) and we post the signed response back for verification.
 *
 * Everything here is base64url, matching what navigator.credentials uses in
 * JSON and what the backend's lbuchs/webauthn expects.
 *
 * The server sends WebAuthn credential hints with the options, so the
 * browser's dialog opens on the phone-QR (hybrid) flow; the hints pass
 * through here untouched along with every other publicKey field.
 */

export function toBase64Url(buffer: ArrayBuffer | Uint8Array): string {
  const bytes = buffer instanceof Uint8Array ? buffer : new Uint8Array(buffer);
  let binary = '';
  for (let i = 0; i < bytes.length; i += 1) binary += String.fromCharCode(bytes[i]);
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

export function base64urlToUint8Array(encoded: string): Uint8Array {
  const padded = encoded.replace(/-/g, '+').replace(/_/g, '/');
  const binary = atob(padded.padEnd(padded.length + ((4 - (padded.length % 4)) % 4), '='));
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
  return bytes;
}

/**
 * Which authenticator the browser's passkey dialog should open on:
 * 'hybrid' shows a QR code to scan with a phone, 'client-device' uses this
 * device's own authenticator (Windows Hello, Touch ID). These are the WebAuthn
 * Level 3 hint values; the server sends its own order and the button the user
 * pressed overrides it for that one ceremony.
 */
export type PasskeyHint = 'hybrid' | 'client-device';

/** Replaces the server's hint order for a single ceremony, when chosen. */
function preferHint(options: Record<string, unknown>, hint?: PasskeyHint): Record<string, unknown> {
  return hint ? { ...options, hints: [hint] } : options;
}

/** Server options arrive with base64url binary fields the browser needs as ArrayBuffers. */
function prepareCreationOptions(options: Record<string, unknown>): CredentialCreationOptions {
  const publicKey = { ...options } as Record<string, unknown>;
  publicKey.challenge = base64urlToUint8Array(options.challenge as string);
  if (publicKey.user) {
    const user = { ...(publicKey.user as Record<string, unknown>) };
    user.id = base64urlToUint8Array(user.id as string);
    publicKey.user = user;
  }
  for (const key of ['excludeCredentials', 'allowCredentials']) {
    const list = publicKey[key] as { id: string }[] | undefined;
    if (list) {
      publicKey[key] = list.map((c) => ({ ...c, id: base64urlToUint8Array(c.id) }));
    }
  }
  return { publicKey: publicKey as unknown as CredentialCreationOptions['publicKey'] };
}

function prepareRequestOptions(options: Record<string, unknown>): CredentialRequestOptions {
  const publicKey = { ...options } as Record<string, unknown>;
  publicKey.challenge = base64urlToUint8Array(options.challenge as string);
  const allow = publicKey.allowCredentials as { id: string }[] | undefined;
  if (allow) {
    publicKey.allowCredentials = allow.map((c) => ({ ...c, id: base64urlToUint8Array(c.id) }));
  }
  return { publicKey: publicKey as unknown as CredentialRequestOptions['publicKey'] };
}

/** Runs navigator.credentials.create and returns base64url fields for the server. */
export async function createCredential(
  options: Record<string, unknown>,
  hint?: PasskeyHint,
): Promise<{
  client_data: string;
  attestation_object: string;
}> {
  const credential = (await navigator.credentials.create(
    prepareCreationOptions(preferHint(options, hint)),
  )) as
    | PublicKeyCredential
    | null;
  if (!credential) throw new Error('Passkey creation was cancelled.');
  const response = credential.response as AuthenticatorAttestationResponse;
  return {
    client_data: toBase64Url(response.clientDataJSON),
    attestation_object: toBase64Url(response.attestationObject),
  };
}

/** Runs navigator.credentials.get and returns base64url fields for the server. */
export async function getAssertion(
  options: Record<string, unknown>,
  hint?: PasskeyHint,
): Promise<{
  credential_id: string;
  client_data: string;
  authenticator_data: string;
  signature: string;
}> {
  const credential = (await navigator.credentials.get(
    prepareRequestOptions(preferHint(options, hint)),
  )) as
    | PublicKeyCredential
    | null;
  if (!credential) throw new Error('Passkey sign-in was cancelled.');
  const response = credential.response as AuthenticatorAssertionResponse;
  return {
    credential_id: credential.id,
    client_data: toBase64Url(response.clientDataJSON),
    authenticator_data: toBase64Url(response.authenticatorData),
    signature: toBase64Url(response.signature),
  };
}

/* ---- API calls ---------------------------------------------------------- */

export interface PasskeyOptions {
  public_key: Record<string, unknown>;
  challenge_token: string;
  expires_in: number;
}

export async function startLoginPasskey(challengeToken: string): Promise<PasskeyOptions> {
  const { data } = await apiClient.post<ApiSuccessResponse<PasskeyOptions>>('/login/passkey/options', {
    challenge_token: challengeToken,
  });
  return data.data;
}

export async function verifyLoginPasskey(
  challengeToken: string,
  assertion: Awaited<ReturnType<typeof getAssertion>>,
): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ user: User }>>('/login/passkey/verify', {
    challenge_token: challengeToken,
    ...assertion,
  });
  return data.data.user;
}

export async function startPasskeySetup(challengeToken: string): Promise<PasskeyOptions> {
  const { data } = await apiClient.post<ApiSuccessResponse<PasskeyOptions>>(
    '/login/passkey/register/options',
    { challenge_token: challengeToken },
  );
  return data.data;
}

/** Enrols a passkey and signs the user in (they already proved their password). */
export async function finishPasskeySetup(
  challengeToken: string,
  created: Awaited<ReturnType<typeof createCredential>>,
): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ user: User }>>(
    '/login/passkey/register/verify',
    { challenge_token: challengeToken, ...created },
  );
  return data.data.user;
}

export function isWebAuthnAvailable(): boolean {
  return typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials;
}

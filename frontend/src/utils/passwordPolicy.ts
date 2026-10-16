import { z } from 'zod';

/**
 * Client-side mirror of the backend password policy (Password::defaults() in
 * backend/app/Providers/AppServiceProvider.php). The backend additionally
 * rejects passwords found in known data breaches, which can only be checked
 * server-side.
 */
export const PASSWORD_POLICY_HINT =
  'At least 10 characters, with upper- and lowercase letters and a number.';

export const strongPassword = z
  .string()
  .min(10, 'Password must be at least 10 characters')
  .regex(/[a-z]/, 'Password must contain a lowercase letter')
  .regex(/[A-Z]/, 'Password must contain an uppercase letter')
  .regex(/[0-9]/, 'Password must contain a number');

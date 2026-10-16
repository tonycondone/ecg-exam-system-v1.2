/* eslint-disable react-refresh/only-export-components */
import { createContext, useCallback, useEffect, useMemo, useState } from 'react';
import { queryClient } from '@/api/queryClient';
import type { ReactNode } from 'react';
import {
  changeTemporaryPassword,
  fetchCurrentUser,
  isTwoFactorChallenge,
  login as loginRequest,
  logout as logoutRequest,
  verifyTwoFactor as verifyTwoFactorRequest,
} from '@/api/auth';
import type { ChangePasswordPayload, LoginPayload, LoginResult } from '@/api/auth';
import type { User } from '@/types';

export interface AuthContextValue {
  user: User | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  /** Password step. Resolves to a 2FA challenge unless 2FA is disabled. */
  login: (payload: LoginPayload) => Promise<LoginResult>;
  /** Authenticator-code step; signs the user in on success. */
  verifyTwoFactor: (challengeToken: string, code: string) => Promise<User>;
  logout: () => Promise<void>;
  changePassword: (payload: ChangePasswordPayload) => Promise<User>;
}

export const AuthContext = createContext<AuthContextValue | undefined>(undefined);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [isLoading, setIsLoading] = useState(true);

  useEffect(() => {
    let isMounted = true;

    fetchCurrentUser()
      .then((fetchedUser) => {
        if (isMounted) setUser(fetchedUser);
      })
      .catch(() => {
        if (isMounted) setUser(null);
      })
      .finally(() => {
        if (isMounted) setIsLoading(false);
      });

    return () => {
      isMounted = false;
    };
  }, []);

  const login = useCallback(async (payload: LoginPayload) => {
    const result = await loginRequest(payload);
    // A 2FA challenge means the user is NOT signed in yet.
    if (!isTwoFactorChallenge(result)) {
      setUser(result.user);
    }
    return result;
  }, []);

  const verifyTwoFactor = useCallback(async (challengeToken: string, code: string) => {
    const signedInUser = await verifyTwoFactorRequest(challengeToken, code);
    setUser(signedInUser);
    return signedInUser;
  }, []);

  const logout = useCallback(async () => {
    await logoutRequest();
    void queryClient.clear();
    setUser(null);
  }, []);

  const changePassword = useCallback(async (payload: ChangePasswordPayload) => {
    const updatedUser = await changeTemporaryPassword(payload);
    setUser(updatedUser);
    return updatedUser;
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      isAuthenticated: user !== null,
      isLoading,
      login,
      verifyTwoFactor,
      logout,
      changePassword,
    }),
    [user, isLoading, login, verifyTwoFactor, logout, changePassword],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

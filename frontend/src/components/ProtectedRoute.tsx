import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { Spinner } from '@/components/Spinner';
import type { UserRole } from '@/types';

interface ProtectedRouteProps {
  children: ReactNode;
  /** If omitted, any authenticated user may access the route. */
  allowedRoles?: UserRole[];
}

/**
 * Route guard: redirects unauthenticated users to /login (preserving the
 * attempted location), and users lacking a required role to /unauthorized.
 */
export function ProtectedRoute({ children, allowedRoles }: ProtectedRouteProps) {
  const { isAuthenticated, isLoading, user } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return <Spinner label="Checking session…" />;
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  // A temporary password from an IT admin must be replaced before anything
  // else (the backend refuses other API calls until it is).
  if (user?.must_change_password && location.pathname !== '/change-password') {
    return <Navigate to="/change-password" replace />;
  }

  if (allowedRoles && allowedRoles.length > 0 && user && !allowedRoles.includes(user.role)) {
    return <Navigate to="/unauthorized" replace />;
  }

  return <>{children}</>;
}

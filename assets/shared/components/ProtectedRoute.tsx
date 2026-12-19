import { useAuth } from '../../features/auth/hooks/useAuth';
import { AccessDeniedPage } from './AccessDeniedPage';
import { LoadErrorPage } from './LoadErrorPage';

interface ProtectedRouteProps {
  children: React.ReactNode;
}

export function ProtectedRoute({ children }: ProtectedRouteProps) {
  const { isAuthenticated, isInitialized, isLoading, isUnreachable } = useAuth();

  if (!isInitialized || isLoading) {
    return <div className="skeleton" style={{ minHeight: '100vh' }} />;
  }

  if (isUnreachable) {
    return <LoadErrorPage />;
  }

  if (!isAuthenticated) {
    return <AccessDeniedPage />;
  }

  return <>{children}</>;
}

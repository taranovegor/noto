export const SESSION_EXPIRED = 'session_expired';

const RELOAD_KEY = 'sessionReloadAt';
const RELOAD_GUARD_MS = 30_000;

/**
 * Cloudflare Access answers an expired session with a redirect to its login page.
 * A cross-origin redirect makes fetch fail the same way a lost network does,
 * so a request with manual redirect tells the two apart.
 */
export async function isRedirectedToLogin(): Promise<boolean> {
  try {
    const response = await fetch('/api/users/me', { redirect: 'manual' });
    return response.type === 'opaqueredirect';
  } catch {
    return false;
  }
}

export function isSessionExpired(err: unknown): boolean {
  return (
    typeof err === 'object' &&
    err !== null &&
    (err as { status?: unknown }).status === 'CUSTOM_ERROR' &&
    (err as { error?: unknown }).error === SESSION_EXPIRED
  );
}

/**
 * Reloads the page so Cloudflare Access sends the user to its login page.
 * Returns false without reloading if it already reloaded in the last 30 s,
 * which stops a reload loop when the login does not clear the error.
 */
export function reloadToLogin(): boolean {
  const last = Number(sessionStorage.getItem(RELOAD_KEY) ?? 0);
  if (Date.now() - last < RELOAD_GUARD_MS) {
    return false;
  }

  sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
  window.location.reload();

  return true;
}

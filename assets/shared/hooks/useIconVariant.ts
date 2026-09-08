import { useCallback, useEffect, useState } from 'react';

export type IconVariant = 'system' | 'light' | 'dark' | 'tinted';

const ICON_VARIANT_KEY = 'iconVariant';

function readStoredIconVariant(): IconVariant {
  try {
    const stored = localStorage.getItem(ICON_VARIANT_KEY);
    if (stored === 'light' || stored === 'dark' || stored === 'tinted') return stored;
  } catch {
    // localStorage unavailable — fall back to system
  }
  return 'system';
}

const ICON_HREF = '/icons/icon-180.png';

function applyIconVariant(variant: IconVariant): void {
  const href =
    variant === 'dark' || variant === 'tinted'
      ? ICON_HREF.replace(/(\.\w+)$/, `-${variant}$1`)
      : ICON_HREF;
  document.querySelector('link[rel="apple-touch-icon"]')?.setAttribute('href', href);
}

export function useIconVariant() {
  const [variant, setVariantState] = useState<IconVariant>(readStoredIconVariant);

  useEffect(() => {
    applyIconVariant(variant);
  }, [variant]);

  const setVariant = useCallback((next: IconVariant) => {
    setVariantState(next);
    try {
      if (next === 'system') {
        localStorage.removeItem(ICON_VARIANT_KEY);
      } else {
        localStorage.setItem(ICON_VARIANT_KEY, next);
      }
    } catch {
      // localStorage unavailable — won't persist across reloads
    }
  }, []);

  return { variant, setVariant };
}

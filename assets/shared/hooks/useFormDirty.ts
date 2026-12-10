import { useState, useMemo, useCallback, useRef } from 'react';

export function useFormDirty<T>(current: T): {
  isDirty: boolean;
  markSaved: (saved: T) => void;
  /** Returns the last value passed to markSaved, or null before the first call. */
  getSaved: () => T | null;
} {
  const [baseline, setBaseline] = useState<string | null>(null);
  const baselineRef = useRef<string | null>(null);

  const isDirty = useMemo(
    () => baseline !== null && JSON.stringify(current) !== baseline,
    [current, baseline],
  );

  const markSaved = useCallback((saved: T) => {
    const json = JSON.stringify(saved);
    baselineRef.current = json;
    setBaseline(json);
  }, []);

  const getSaved = useCallback(
    () => (baselineRef.current === null ? null : (JSON.parse(baselineRef.current) as T)),
    [],
  );

  return { isDirty, markSaved, getSaved };
}

import React, { useMemo } from 'react';
import type { ColorOption } from '../types';
import { ConflictHover } from './FieldSuggestion';
import type { FieldSuggestionProps } from './FieldSuggestion';
import styles from './InlineSelect.module.css';

interface InlineSelectProps<T extends string> {
  options: ColorOption<T>[];
  value: T | undefined;
  emptyLabel?: string;
  onChange: (value: T | undefined) => void;
  /** The value set elsewhere while the user changed it too: its option is outlined, with Accept and Reject on hover. */
  suggestion?:
    | (FieldSuggestionProps<T | undefined> & {
        /** The label of the empty value, shown when the suggestion clears the field. */
        emptyLabel: string;
      })
    | null;
}

function InlineSelectInner<T extends string>({
  options,
  value,
  emptyLabel,
  onChange,
  suggestion,
}: InlineSelectProps<T>) {
  const optStyles = useMemo(() => {
    const map = new Map<string, React.CSSProperties>();
    for (const opt of options) {
      map.set(opt.value, { '--opt-bg': opt.bg, '--opt-text': opt.text });
    }
    return map;
  }, [options]);

  return (
    <div className={styles.group}>
      {!value && emptyLabel && <span className={styles.emptyLabel}>{emptyLabel}</span>}
      {options.map((opt) => {
        const active = value === opt.value;
        const button = (
          <button
            key={opt.value}
            type="button"
            onClick={() => onChange(active ? undefined : opt.value)}
            className={`${styles.option} ${active ? styles.active : styles.inactive} ${suggestion?.value === opt.value ? styles.suggested : ''}`}
            style={optStyles.get(opt.value)}
          >
            {opt.label}
          </button>
        );

        return suggestion?.value === opt.value ? (
          <ConflictHover
            key={opt.value}
            onAccept={suggestion.onAccept}
            onReject={suggestion.onReject}
          >
            {button}
          </ConflictHover>
        ) : (
          button
        );
      })}
      {suggestion && suggestion.value === undefined && (
        <ConflictHover onAccept={suggestion.onAccept} onReject={suggestion.onReject}>
          <span className={`${styles.option} ${styles.inactive} ${styles.suggested}`}>
            {suggestion.emptyLabel}
          </span>
        </ConflictHover>
      )}
    </div>
  );
}

// `as typeof` preserves the generic signature for callers.
// React.memo alone loses it because memo's type overloads don't
// forward generics — the cast restores inference at the call site.
export const InlineSelect = React.memo(InlineSelectInner) as typeof InlineSelectInner;

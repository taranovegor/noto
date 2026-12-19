import { useMemo } from 'react';
import { Check, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { mergeWords } from '../utils';
import styles from './MergeConflict.module.css';

/** A value changed elsewhere, waiting for the user's choice. */
export interface FieldSuggestionProps<V> {
  /** The other side's value. */
  value: V;
  /** Takes the other side's value. */
  onAccept: () => void;
  /** Keeps the user's value; left out when the user's value cannot be kept. */
  onReject?: () => void;
}

interface ConflictHoverProps {
  children: ReactNode;
  onAccept: () => void;
  onReject?: () => void;
}

interface ConflictButtonsProps {
  onAccept: () => void;
  onReject?: () => void;
  /** What Accept takes, for its tooltip. */
  acceptTitle?: string;
  /** What Reject keeps, for its tooltip. */
  rejectTitle?: string;
}

/** The Accept and Reject pair every conflict and suggested change offers. */
export function ConflictButtons({
  onAccept,
  onReject,
  acceptTitle = 'Take the saved version',
  rejectTitle = 'Keep yours',
}: ConflictButtonsProps) {
  return (
    <span className={styles.actions}>
      {/* Mouse down must not move focus, or the editor loses its selection. */}
      <button
        type="button"
        className={styles.accept}
        title={acceptTitle}
        onMouseDown={(e) => e.preventDefault()}
        onClick={onAccept}
      >
        <Check size={14} strokeWidth={2} />
        Accept
      </button>
      {onReject && (
        <button
          type="button"
          className={styles.reject}
          title={rejectTitle}
          onMouseDown={(e) => e.preventDefault()}
          onClick={onReject}
        >
          <X size={14} strokeWidth={2} />
          Reject
        </button>
      )}
    </span>
  );
}

/** Accept and Reject, shown under the nearest positioned element while a ConflictHover is hovered. */
function ConflictActions({ onAccept, onReject }: Omit<ConflictHoverProps, 'children'>) {
  return (
    <span className={styles.popover}>
      <ConflictButtons onAccept={onAccept} onReject={onReject} />
    </span>
  );
}

/** Shows Accept and Reject under its content while the pointer is over it or it has focus. */
export function ConflictHover({ children, onAccept, onReject }: ConflictHoverProps) {
  return (
    // The wrapper takes focus so a tap on touch screens opens the buttons too.
    <span className={styles.change} tabIndex={0}>
      {children}
      <ConflictActions onAccept={onAccept} onReject={onReject} />
    </span>
  );
}

/** A green chip with the value a field got elsewhere, next to the field. */
export function SuggestedValue({ value, onAccept, onReject }: FieldSuggestionProps<ReactNode>) {
  return (
    <ConflictHover onAccept={onAccept} onReject={onReject}>
      <ins className={styles.chip}>{value}</ins>
    </ConflictHover>
  );
}

interface SuggestedTextProps {
  /** The user's value. */
  mine: string;
  /** The value from elsewhere with its Accept and Reject; null when the field has no conflict. */
  suggestion: FieldSuggestionProps<string> | null;
  /** The field's class, so the tracked text looks like the field it replaces. */
  className: string;
  /** The field itself, shown while there is no conflict. */
  children: ReactNode;
}

/**
 * A one-line text field that shows, in its place, the user's text with the words
 * changed elsewhere tracked in it, until the user accepts or rejects them.
 */
export function SuggestedText({ mine, suggestion, className, children }: SuggestedTextProps) {
  const theirs = suggestion?.value;
  // With the user's text as the base, every difference is the other side's change.
  const parts = useMemo(
    () => (theirs === undefined ? [] : mergeWords(mine, mine, theirs)),
    [mine, theirs],
  );

  if (!suggestion) return <>{children}</>;

  // The buttons sit under the first change, not under the start of the text.
  const first = parts.findIndex((part) => part.kind === 'change');

  return (
    <div className={`${className} ${styles.trackedField}`}>
      {/* The whole text takes focus so a tap on touch screens opens the buttons too. */}
      <span className={styles.change} tabIndex={0}>
        {parts.map((part, i) =>
          part.kind === 'text' ? (
            <span key={i}>{part.text}</span>
          ) : (
            <span key={i} className={i === first ? styles.anchor : undefined}>
              {part.mine && <del className={styles.removed}>{part.mine}</del>}
              {part.theirs && <ins className={styles.added}>{part.theirs}</ins>}
              {i === first && (
                <ConflictActions onAccept={suggestion.onAccept} onReject={suggestion.onReject} />
              )}
            </span>
          ),
        )}
      </span>
    </div>
  );
}

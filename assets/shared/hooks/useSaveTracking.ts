import { useCallback, useEffect, useRef, useState } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import { useBlocker, useNavigate } from 'react-router-dom';
import { AlertCircle, Check, Loader2, Save } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ActionBarButton } from '../../layout/ActionBarContext';
import { parseError } from '../utils';
import { useFormDirty } from './useFormDirty';

type SaveStatus = 'idle' | 'saved' | 'error';

/** How long the saved mark stays on the button, in ms. */
const SAVED_STATUS_DURATION = 2000;

/** Delay between the last edit and the draft write, in ms. */
const DRAFT_WRITE_DELAY = 800;

/** Age after which a draft of a record that was never opened again is removed, in ms. */
const DRAFT_TTL = 30 * 24 * 60 * 60 * 1000;

const STATUS_BUTTONS: Record<NonNullable<ActionBarButton['status']>, SaveButton> = {
  busy: { icon: Loader2, label: 'Saving', status: 'busy' },
  success: { icon: Check, label: 'Saved', status: 'success' },
  error: { icon: AlertCircle, label: 'Save failed, tap to retry', status: 'error' },
};

const IDLE_BUTTON: SaveButton = { icon: Save, label: 'Save' };

interface SaveButton {
  icon: LucideIcon;
  label: string;
  status?: ActionBarButton['status'];
}

/** Unsaved edits of an existing record, tied to the record version they started from. */
interface EditDraft<T> {
  form: T;
  baseUpdatedAt: string;
  /** Write time, in ms since the epoch. */
  savedAt: number;
}

interface SaveTrackingOptions<T> {
  form: T;
  setForm: Dispatch<SetStateAction<T>>;
  /** The record as the server returned it, in form shape; null until it loads or for a new record. */
  server: T | null;
  serverUpdatedAt: string | undefined;
  isNew: boolean;
  /** Id of the edited record; null, undefined or 'new' for a new record. */
  recordId: string | null | undefined;
  /** localStorage key prefix for unsaved edits of existing records of this type. */
  draftPrefix: string;
  /** Turns the form into the body sent to the server. */
  normalize: (form: T) => T;
  saving: boolean;
  onError: (message: string | null) => void;
}

function sameValue<T>(a: T, b: T): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

function readDraft<T>(key: string): EditDraft<T> | null {
  try {
    const raw = localStorage.getItem(key);
    return raw ? (JSON.parse(raw) as EditDraft<T>) : null;
  } catch {
    return null;
  }
}

function removeStaleDrafts(prefix: string): void {
  const now = Date.now();
  const staleKeys = Object.keys(localStorage).filter((key) => {
    if (!key.startsWith(`${prefix}:`)) return false;
    const savedAt = readDraft(key)?.savedAt;

    return typeof savedAt !== 'number' || now - savedAt > DRAFT_TTL;
  });
  staleKeys.forEach((key) => localStorage.removeItem(key));
}

/**
 * Tracks unsaved edits of an editor form and the state of its save request.
 * Keeps edits made while a request is in flight, stores unsaved edits of an existing
 * record in localStorage and asks before leaving the page with unsaved edits.
 */
export function useSaveTracking<T>({
  form,
  setForm,
  server,
  serverUpdatedAt,
  isNew,
  recordId,
  draftPrefix,
  normalize,
  saving,
  onError,
}: SaveTrackingOptions<T>) {
  const [saveStatus, setSaveStatus] = useState<SaveStatus>('idle');
  // The body of the request in flight; null when no request is in flight.
  const sentRef = useRef<T | null>(null);
  const savingRef = useRef(false);
  // Set while save() navigates away, so the leave warning does not stop it.
  const leavingRef = useRef(false);
  const navigate = useNavigate();

  const { isDirty, markSaved, getSaved } = useFormDirty(form);

  const draftKey = `${draftPrefix}:${recordId}`;
  const restoreDraft = useCallback(() => readDraft<T>(draftKey), [draftKey]);
  const clearDraft = useCallback(() => localStorage.removeItem(draftKey), [draftKey]);

  useEffect(() => removeStaleDrafts(draftPrefix), [draftPrefix]);

  useEffect(() => {
    if (isNew || !isDirty || !serverUpdatedAt) return;

    const timer = setTimeout(() => {
      const draft: EditDraft<T> = { form, baseUpdatedAt: serverUpdatedAt, savedAt: Date.now() };
      localStorage.setItem(draftKey, JSON.stringify(draft));
    }, DRAFT_WRITE_DELAY);

    return () => clearTimeout(timer);
  }, [draftKey, form, serverUpdatedAt, isNew, isDirty]);

  useEffect(() => {
    if (server === null) return;

    const saved = getSaved();
    const sent = sentRef.current;
    sentRef.current = null;

    if (saved === null) {
      // First load: bring back unsaved edits, unless the record changed since they started.
      const draft = restoreDraft();
      if (draft && draft.baseUpdatedAt === serverUpdatedAt) {
        setForm(draft.form);
      } else {
        clearDraft();
        setForm(server);
      }
    } else {
      // Keep edits made while a request was in flight: the server copy replaces
      // only a form with no edits beyond the saved or the sent version.
      setForm((prev) =>
        sameValue(prev, saved) || (sent !== null && sameValue(normalize(prev), sent))
          ? server
          : prev,
      );
    }

    markSaved(server);
  }, [server, serverUpdatedAt, getSaved, markSaved, restoreDraft, clearDraft, setForm, normalize]);

  useEffect(() => {
    if (saveStatus !== 'saved') return;

    const timer = setTimeout(() => setSaveStatus('idle'), SAVED_STATUS_DURATION);

    return () => clearTimeout(timer);
  }, [saveStatus]);

  const hasUnsavedChanges = !isNew && isDirty;

  const blocker = useBlocker(
    ({ currentLocation, nextLocation }) =>
      hasUnsavedChanges &&
      !leavingRef.current &&
      currentLocation.pathname !== nextLocation.pathname,
  );

  useEffect(() => {
    if (blocker.state !== 'blocked') return;

    if (window.confirm('You have unsaved changes. Leave without saving?')) {
      clearDraft();
      blocker.proceed();
    } else {
      blocker.reset();
    }
  }, [blocker, clearDraft]);

  useEffect(() => {
    if (!hasUnsavedChanges) return;

    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);

    return () => window.removeEventListener('beforeunload', warn);
  }, [hasUnsavedChanges]);

  /**
   * Sends the normalized form with `request`. Does nothing while a request is in flight.
   * If `request` returns a path, opens it after the save. Reports a failed request
   * through onError and keeps the form as it is.
   */
  const save = async (request: (body: T) => Promise<string | void>) => {
    if (savingRef.current) return;

    const body = normalize(form);
    onError(null);
    setSaveStatus('idle');
    savingRef.current = true;
    sentRef.current = body;

    try {
      const nextPath = await request(body);
      if (!isNew) clearDraft();
      setSaveStatus('saved');
      if (nextPath) {
        leavingRef.current = true;
        await navigate(nextPath);
        leavingRef.current = false;
      }
    } catch (err: unknown) {
      sentRef.current = null;
      setSaveStatus('error');
      onError(parseError(err).message);
    } finally {
      savingRef.current = false;
    }
  };

  const buttonStatus: ActionBarButton['status'] = saving
    ? 'busy'
    : saveStatus === 'error'
      ? 'error'
      : saveStatus === 'saved' && !isDirty
        ? 'success'
        : undefined;
  const saveButton = buttonStatus ? STATUS_BUTTONS[buttonStatus] : IDLE_BUTTON;

  return { isDirty, markSaved, save, saveButton };
}

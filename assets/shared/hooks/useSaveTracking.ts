import { useCallback, useEffect, useRef, useState } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import { useBlocker, useNavigate } from 'react-router-dom';
import { AlertCircle, Check, Loader2, Save } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ActionBarButton } from '../../layout/ActionBarContext';
import { hasConflictMarkers, mergeForm, parseError } from '../utils';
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

/** Unsaved edits of an existing record, with the record copy they started from. */
interface EditDraft<T> {
  form: T;
  /** The record as the server returned it when the edits started, in form shape. */
  base: T;
  baseVersion: number;
  /** Short fields changed elsewhere and not resolved yet, with the other side's values. */
  fieldConflicts?: Partial<T>;
  /** Write time, in ms since the epoch. */
  savedAt: number;
}

/** Sends the body with the version it is based on; may return a path to open after the save. */
type SaveRequest<T> = (body: T, version: number | undefined) => Promise<string | void>;

interface SaveTrackingOptions<T extends object> {
  form: T;
  setForm: Dispatch<SetStateAction<T>>;
  /** The record as the server returned it, in form shape; null until it loads or for a new record. */
  server: T | null;
  serverVersion: number | undefined;
  /**
   * The record's update time. Only brings back drafts written before records had
   * versions, which the record's time tells apart from a record changed since.
   */
  serverUpdatedAt: string | undefined;
  /** Long text fields that merge line by line when the record changes elsewhere. */
  textFields: ReadonlyArray<keyof T>;
  isNew: boolean;
  /** Id of the edited record; null, undefined or 'new' for a new record. */
  recordId: string | null | undefined;
  /** localStorage key prefix for unsaved edits of existing records of this type. */
  draftPrefix: string;
  /** Turns the form into the body sent to the server. */
  normalize: (form: T) => T;
  saving: boolean;
  onError: (message: string | null) => void;
  /** Loads the current record after the server refused a save because the record changed. */
  onConflict: () => unknown;
}

function isEmpty(value: unknown): boolean {
  return value === undefined || value === null || value === '';
}

function sameValue<T>(a: T, b: T): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

/** A draft written before records had versions: the edits and the record time they started from. */
interface LegacyDraft<T> {
  form: T;
  baseUpdatedAt: string;
  savedAt: number;
}

function parseDraft(key: string): Record<string, unknown> | null {
  try {
    const raw = localStorage.getItem(key);
    const draft: unknown = raw ? JSON.parse(raw) : null;
    return typeof draft === 'object' && draft !== null ? (draft as Record<string, unknown>) : null;
  } catch {
    return null;
  }
}

function readDraft<T>(key: string): EditDraft<T> | LegacyDraft<T> | null {
  const draft = parseDraft(key);
  if (draft === null || draft.form === undefined) return null;
  if (draft.base !== undefined && typeof draft.baseVersion === 'number') {
    return draft as unknown as EditDraft<T>;
  }
  return typeof draft.baseUpdatedAt === 'string' ? (draft as unknown as LegacyDraft<T>) : null;
}

const CHANGED_ELSEWHERE =
  'This record changed elsewhere. Your edits are kept: check them against the saved version and save again.';
// How long a refused save waits for the record's new copy before it asks the user.
const RECOVERY_TIMEOUT = 3000;

function isPreconditionFailed(err: unknown): boolean {
  return typeof err === 'object' && err !== null && (err as { status?: unknown }).status === 412;
}

function mergeNotice(conflicts: number): string {
  return conflicts === 0
    ? 'This record changed elsewhere. Your unsaved edits are merged into it: check them and save.'
    : `This record changed elsewhere, and ${conflicts === 1 ? '1 place conflicts' : `${conflicts} places conflict`} with your edits. Pick a version in each conflict and save.`;
}

function removeStaleDrafts(prefix: string): void {
  const now = Date.now();
  const staleKeys = Object.keys(localStorage).filter((key) => {
    if (!key.startsWith(`${prefix}:`)) return false;
    const savedAt = parseDraft(key)?.savedAt;

    return typeof savedAt !== 'number' || now - savedAt > DRAFT_TTL;
  });
  staleKeys.forEach((key) => localStorage.removeItem(key));
}

/**
 * Tracks unsaved edits of an editor form and the state of its save request.
 * Keeps edits made while a request is in flight, stores unsaved edits of an existing
 * record in localStorage and asks before leaving the page with unsaved edits.
 *
 * When the record changes elsewhere, merges the unsaved edits into the new copy.
 * A save sends the version of the copy the edits are based on, so the server refuses
 * it if the record changed since; the hook then loads the record and merges again.
 */
export function useSaveTracking<T extends object>({
  form,
  setForm,
  server,
  serverVersion,
  serverUpdatedAt,
  textFields,
  isNew,
  recordId,
  draftPrefix,
  normalize,
  saving,
  onError,
  onConflict,
}: SaveTrackingOptions<T>) {
  const [saveStatus, setSaveStatus] = useState<SaveStatus>('idle');
  // The body of the request in flight; null when no request is in flight.
  const sentRef = useRef<T | null>(null);
  // Set when the server refused a save because the record changed: the save to retry
  // once the merge into the new copy is clean.
  const retryRef = useRef<SaveRequest<T> | null>(null);
  // Set when the clean merge is in the form: the next render sends the retry.
  const [retryPending, setRetryPending] = useState<{ request: SaveRequest<T> } | null>(null);
  // True from a refused save until its retry ends or the merge asks the user to pick:
  // the page keeps showing the save as in progress, with no message in between.
  const [recovering, setRecovering] = useState(false);
  const savingRef = useRef(false);
  // Set while save() navigates away, so the leave warning does not stop it.
  const leavingRef = useRef(false);
  const navigate = useNavigate();
  // The latest form, for effects that must not rerun on every edit.
  const formRef = useRef(form);
  formRef.current = form;
  // Latest callbacks and field list from the page, which may pass new values on each render.
  const textFieldsRef = useRef(textFields);
  textFieldsRef.current = textFields;
  const onErrorRef = useRef(onError);
  onErrorRef.current = onError;
  // Set while the page shows the notice about conflicts left to resolve.
  const conflictNoticeRef = useRef(false);
  // Short fields both sides changed differently, with the other side's values.
  const [fieldConflicts, setFieldConflicts] = useState<Partial<T>>({});
  const fieldConflictsRef = useRef(fieldConflicts);
  fieldConflictsRef.current = fieldConflicts;

  const notifyMerge = useCallback((conflicts: number) => {
    conflictNoticeRef.current = conflicts > 0;
    onErrorRef.current(mergeNotice(conflicts));
  }, []);

  useEffect(() => {
    // A field the user set to the other side's value by hand is resolved.
    const settled = (Object.keys(fieldConflicts) as Array<keyof T>).filter((field) =>
      sameValue(form[field], fieldConflicts[field]),
    );
    if (settled.length > 0) {
      setFieldConflicts((prev) => {
        const next = { ...prev };
        settled.forEach((field) => delete next[field]);
        return next;
      });
      return;
    }

    if (!conflictNoticeRef.current || Object.keys(fieldConflicts).length > 0) return;
    if (textFields.some((field) => hasConflictMarkers(String(form[field] ?? '')))) return;

    // The last conflict is resolved: the notice no longer applies.
    conflictNoticeRef.current = false;
    onErrorRef.current(null);
  }, [form, textFields, fieldConflicts]);

  const { isDirty, markSaved, getSaved } = useFormDirty(form);

  const draftKey = `${draftPrefix}:${recordId}`;
  const restoreDraft = useCallback(() => readDraft<T>(draftKey), [draftKey]);
  const clearDraft = useCallback(() => localStorage.removeItem(draftKey), [draftKey]);

  useEffect(() => removeStaleDrafts(draftPrefix), [draftPrefix]);

  useEffect(() => {
    if (isNew || serverVersion === undefined) return;

    if (!isDirty) {
      // Nothing left unsaved, as after taking the server's values: an older draft must not
      // come back. Before the record loads there is nothing to compare, so keep the draft.
      if (getSaved() !== null) clearDraft();
      return;
    }

    const timer = setTimeout(() => {
      const base = getSaved();
      if (base === null) return;
      const draft: EditDraft<T> = {
        form,
        base,
        baseVersion: serverVersion,
        fieldConflicts,
        savedAt: Date.now(),
      };
      localStorage.setItem(draftKey, JSON.stringify(draft));
    }, DRAFT_WRITE_DELAY);

    return () => clearTimeout(timer);
  }, [draftKey, form, serverVersion, isNew, isDirty, getSaved, clearDraft, fieldConflicts]);

  useEffect(() => {
    if (server === null) return;

    const saved = getSaved();
    const sent = sentRef.current;
    sentRef.current = null;
    // Any new copy settles a refused save: the retry applies to this merge only.
    const retry = retryRef.current;
    retryRef.current = null;

    if (saved === null) {
      // First load: bring back unsaved edits, merged into the record if it changed since.
      const draft = restoreDraft();
      if (!draft) {
        clearDraft();
        setForm(server);
      } else if (!('base' in draft)) {
        // Written before versions: safe to bring back only if the record did not change since.
        if (draft.baseUpdatedAt === serverUpdatedAt) {
          setForm(draft.form);
        } else {
          clearDraft();
          setForm(server);
        }
      } else if (draft.baseVersion === serverVersion) {
        setForm(draft.form);
        setFieldConflicts(draft.fieldConflicts ?? {});
      } else {
        const merged = mergeForm(
          draft.base,
          draft.form,
          server,
          textFieldsRef.current,
          draft.fieldConflicts,
        );
        setForm(merged.value);
        setFieldConflicts(merged.fieldConflicts);
        notifyMerge(merged.conflicts);
      }
    } else {
      const prev = formRef.current;
      // The response to our save holds exactly what we sent. Any other copy, even one that
      // arrives while the save is in flight, is a change made elsewhere.
      const ours = sent !== null && sameValue(server, sent);
      if (sameValue(prev, saved) || (ours && sameValue(normalize(prev), sent))) {
        // No edits beyond the saved or the sent version: take the server copy.
        setForm(server);
        setFieldConflicts({});
      } else if (ours) {
        // The response to our save: keep edits made while the request was in flight.
      } else if (!sameValue(server, saved)) {
        // The record changed elsewhere: merge the unsaved edits into the new copy.
        const merged = mergeForm(
          saved,
          prev,
          server,
          textFieldsRef.current,
          fieldConflictsRef.current,
        );
        setForm(merged.value);
        setFieldConflicts(merged.fieldConflicts);
        // Edits the new copy already holds need no word, as when the server stored our
        // save in a slightly different form.
        if (retry !== null && merged.conflicts === 0) {
          // The user asked to save and nothing conflicts: save the merged edits right away.
          setRetryPending({ request: retry });
          return markSaved(server);
        } else if (merged.conflicts > 0 || !sameValue(merged.value, server)) {
          notifyMerge(merged.conflicts);
        }
      } else if (retry !== null) {
        // Only fields outside the form changed: the edits go out again with the new version.
        setRetryPending({ request: retry });
        return markSaved(server);
      }
    }

    if (retry !== null) setRecovering(false);

    markSaved(server);
  }, [
    server,
    serverVersion,
    serverUpdatedAt,
    getSaved,
    markSaved,
    restoreDraft,
    clearDraft,
    setForm,
    normalize,
    notifyMerge,
  ]);

  useEffect(() => {
    if (saveStatus !== 'saved') return;

    const timer = setTimeout(() => setSaveStatus('idle'), SAVED_STATUS_DURATION);

    return () => clearTimeout(timer);
  }, [saveStatus]);

  const hasUnsavedChanges = !isNew && isDirty;

  // Read by the leave check through a ref and turned off on unmount. A hot module reload
  // in development makes React Router keep a stale copy of the check after the page is
  // gone; with the ref that copy stops blocking once the page unmounts.
  const blockLeaveRef = useRef(false);
  useEffect(() => {
    blockLeaveRef.current = hasUnsavedChanges;
    return () => {
      blockLeaveRef.current = false;
    };
  }, [hasUnsavedChanges]);

  const blocker = useBlocker(
    ({ currentLocation, nextLocation }) =>
      blockLeaveRef.current &&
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
   * Sends the normalized form with `request`, along with the version of the record copy
   * the edits are based on. Does nothing while a request is in flight or while the form
   * holds conflict markers. If `request` returns a path, opens it after the save.
   * Reports a failed request through onError and keeps the form as it is.
   */
  const save = async (request: SaveRequest<T>, isRetry = false) => {
    if (savingRef.current) return;

    if (
      Object.keys(fieldConflicts).length > 0 ||
      textFields.some((field) => hasConflictMarkers(String(form[field] ?? '')))
    ) {
      onError('Pick a version in each conflict before saving.');
      return;
    }

    const body = normalize(form);
    onError(null);
    setSaveStatus('idle');
    savingRef.current = true;
    sentRef.current = body;

    try {
      const nextPath = await request(body, serverVersion);
      if (!isNew) clearDraft();
      setSaveStatus('saved');
      if (nextPath) {
        leavingRef.current = true;
        await navigate(nextPath);
        leavingRef.current = false;
      }
    } catch (err: unknown) {
      sentRef.current = null;
      if (isPreconditionFailed(err) && !isRetry) {
        // The record changed since the edits started: load it and merge. A clean merge is
        // saved again at once; a conflict shows the merge's own message.
        setSaveStatus('idle');
        setRecovering(true);
        retryRef.current = request;
        await onConflict();
        // Give the new copy a moment to reach the form; if it never does, say so.
        setTimeout(() => {
          if (retryRef.current !== request) return;
          retryRef.current = null;
          setRecovering(false);
          onError(CHANGED_ELSEWHERE);
        }, RECOVERY_TIMEOUT);
      } else if (isPreconditionFailed(err)) {
        // The retry was refused too: changes keep coming, so the user saves when ready.
        setSaveStatus('idle');
        onError(CHANGED_ELSEWHERE);
        onConflict();
      } else {
        setSaveStatus('error');
        onError(parseError(err).message);
      }
    } finally {
      savingRef.current = false;
      if (isRetry) setRecovering(false);
    }
  };

  const buttonStatus: ActionBarButton['status'] =
    saving || recovering
      ? 'busy'
      : saveStatus === 'error'
        ? 'error'
        : saveStatus === 'saved' && !isDirty
          ? 'success'
          : undefined;
  const saveButton = buttonStatus ? STATUS_BUTTONS[buttonStatus] : IDLE_BUTTON;

  useEffect(() => {
    if (!retryPending) return;
    setRetryPending(null);
    void save(retryPending.request, true);
    // Runs once the merged form and the new version are rendered, so save() sends them.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [retryPending]);

  /** The other side's value of a short field both sides changed, or null when the field has no conflict. */
  const fieldConflict = <K extends keyof T>(field: K): { value: T[K] } | null =>
    field in fieldConflicts ? { value: fieldConflicts[field] as T[K] } : null;

  /** Accept takes the other side's value of the field; Reject keeps the form's. */
  const resolveField = (field: keyof T, accept: boolean) => {
    if (accept && field in fieldConflicts) {
      const value = fieldConflicts[field] as T[keyof T];
      setForm((prev) => ({ ...prev, [field]: value }));
    }
    setFieldConflicts((prev) => {
      const next = { ...prev };
      delete next[field];
      return next;
    });
  };

  /** The other side's value of a short field both sides changed, with its Accept and Reject; null without a conflict. */
  const fieldSuggestion = <K extends keyof T>(
    field: K,
  ): { value: T[K]; onAccept: () => void; onReject?: () => void } | null => {
    const conflict = fieldConflict(field);
    return (
      conflict && {
        value: conflict.value,
        onAccept: () => resolveField(field, true),
        // An empty value is sent as "leave unchanged", so the server would keep the other
        // side's value anyway: only Accept is offered.
        onReject: isEmpty(form[field]) ? undefined : () => resolveField(field, false),
      }
    );
  };

  return {
    isDirty,
    markSaved,
    save,
    saveButton,
    fieldSuggestion,
    /** True while a save is in flight, including the merge and retry after a refused one. */
    isSaving: saving || recovering,
  };
}

import React, { useState, useMemo } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft, Paperclip } from 'lucide-react';
import {
  useGetNoteQuery,
  useCreateNoteMutation,
  useUpdateNoteMutation,
  useAttachNoteAttachmentsMutation,
  useDetachNoteAttachmentMutation,
} from '../store/api';
import { useAttachmentUpload } from '../../attachments';
import {
  useGenerateFlashcardsMutation,
  useLazyGetFlashcardsQuery,
} from '../../flashcards/store/api';
import {
  MarkdownEditor,
  FormShell,
  AttachmentsList,
  Menu,
  SuggestedText,
} from '../../../shared/components';
import { useDraftSave, useDraftRestore, useSaveTracking } from '../../../shared/hooks';
import { useActionBar } from '../../../layout/ActionBarContext';
import { NOTE_DRAFT_KEY } from '../constants';
import { parseError } from '../../../shared/utils';
import { NotePageSkeleton } from './NotePageSkeleton';
import styles from './NotePage.module.css';

interface FormState {
  title: string;
  content: string;
}

const TEXT_FIELDS: ReadonlyArray<keyof FormState> = ['content'];

function normalizeForm(form: FormState): FormState {
  return { title: form.title.trim(), content: form.content.trim() };
}

export function NotePage() {
  const { notebookId, id: noteId } = useParams<{ notebookId: string; id: string }>();
  const navigate = useNavigate();
  const isNew = !noteId || noteId === 'new';

  if (!notebookId) {
    return (
      <FormShell
        backTo="/notebooks"
        error="Notebook not found"
        onSubmit={() => {}}
        showSaveBar={false}
      >
        <div />
      </FormShell>
    );
  }

  return (
    <NotePageInner
      notebookId={notebookId}
      noteId={noteId ?? null}
      isNew={isNew}
      navigate={navigate}
    />
  );
}

interface NotePageInnerProps {
  notebookId: string;
  noteId: string | null;
  isNew: boolean;
  navigate: ReturnType<typeof useNavigate>;
}

function NotePageInner({ notebookId, noteId, isNew, navigate }: NotePageInnerProps) {
  const {
    data: note,
    isLoading,
    error: loadError,
    refetch,
  } = useGetNoteQuery({ notebookId, noteId: noteId ?? '' }, { skip: isNew || !noteId });

  const [createNote, { isLoading: isCreating }] = useCreateNoteMutation();
  const [updateNote, { isLoading: isUpdating }] = useUpdateNoteMutation();
  const [attachNoteAttachments] = useAttachNoteAttachmentsMutation();
  const [detachNoteAttachment] = useDetachNoteAttachmentMutation();
  const [generateFlashcards, { isLoading: isGeneratingFlashcards }] =
    useGenerateFlashcardsMutation();
  const [fetchPendingFlashcards, { data: pendingFlashcardsPage, isFetching: isCheckingPending }] =
    useLazyGetFlashcardsQuery();
  const [
    fetchApprovedFlashcards,
    { data: approvedFlashcardsPage, isFetching: isCheckingApproved },
  ] = useLazyGetFlashcardsQuery();

  const [form, setForm] = useState<FormState>({ title: '', content: '' });
  const [error, setError] = useState<string | null>(null);

  const {
    attachments,
    pendingAttachments,
    uploading: attachUploading,
    uploadProgress,
    uploadingFileName,
    fileInputRef,
    handleFileSelect,
    handleDetach,
  } = useAttachmentUpload({
    isNew,
    existingAttachments: note?.attachments,
    onAttach: (attachmentId) =>
      attachNoteAttachments({ notebookId, noteId: noteId!, attachments: [attachmentId] }).unwrap(),
    onDetach: (attachmentId) =>
      detachNoteAttachment({ notebookId, noteId: noteId!, attachmentId }).unwrap(),
    onError: setError,
  });

  const saving = isCreating || isUpdating;

  const { restore, clear } = useDraftSave(NOTE_DRAFT_KEY, form, isNew);

  const server = useMemo(
    () => (note ? { title: note.title, content: note.content } : null),
    [note],
  );
  const { isDirty, markSaved, save, saveButton, fieldSuggestion, isSaving } = useSaveTracking({
    form,
    setForm,
    server,
    serverVersion: note?.version,
    serverUpdatedAt: note?.updatedAt,
    textFields: TEXT_FIELDS,
    isNew,
    recordId: noteId,
    draftPrefix: NOTE_DRAFT_KEY,
    normalize: normalizeForm,
    saving,
    onError: setError,
    onConflict: refetch,
  });

  useDraftRestore(isNew, restore, setForm, markSaved);

  const handleSave = async () => {
    if (!form.title.trim()) {
      setError('Title is required');
      return;
    }

    await save(async (body, version) => {
      if (isNew) {
        const created = await createNote({
          notebookId,
          body: { ...body, attachments: pendingAttachments.map((a) => a.id) },
        }).unwrap();
        clear();
        return `/notebooks/${notebookId}/notes/${created.id}`;
      } else {
        await updateNote({ notebookId, noteId: noteId!, body, version }).unwrap();
      }
    });
  };

  const handleGenerateFlashcards = async () => {
    if (isNew || !noteId || isGeneratingFlashcards) return;

    setError(null);
    try {
      await generateFlashcards({ sourceId: noteId, instructions: undefined }).unwrap();
    } catch (err: unknown) {
      setError(parseError(err).message || 'Failed to generate flashcards');
    }
  };

  // Counts are checked lazily, only when the menu opens: count-only queries
  // (limit=0 → empty data + total), so no card rows are fetched. Pending and
  // approved are counted separately so the menu can route to review vs. study.
  const pendingFlashcards = pendingFlashcardsPage?.pagination.total ?? 0;
  const approvedFlashcards = approvedFlashcardsPage?.pagination.total ?? 0;
  const hasFlashcards = pendingFlashcards + approvedFlashcards > 0;
  const isCheckingFlashcards = isCheckingPending || isCheckingApproved;

  const checkFlashcards = () => {
    if (isNew || !noteId) return;
    void fetchPendingFlashcards({ source: noteId, approved: false, limit: 0 });
    void fetchApprovedFlashcards({ source: noteId, approved: true, limit: 0 });
  };

  const flashcardsLabel = isCheckingFlashcards
    ? 'Flashcards…'
    : hasFlashcards
      ? 'Show flashcards'
      : isGeneratingFlashcards
        ? 'Generating flashcards…'
        : 'Generate flashcards';

  const handleFlashcardsAction = () => {
    if (isCheckingFlashcards || !noteId) return;

    // Pending cards open the approval queue; approved-only notes go straight to study.
    if (pendingFlashcards > 0) {
      navigate(`/notebooks/${notebookId}/notes/${noteId}/flashcards`);

      return;
    }

    if (approvedFlashcards > 0) {
      navigate(`/flashcards/study?source=${noteId}&title=${encodeURIComponent(form.title.trim())}`);

      return;
    }

    void handleGenerateFlashcards();
  };

  const shownError = error ?? (loadError ? 'Failed to load note' : null);

  useActionBar({
    backButton: {
      icon: ArrowLeft,
      label: 'Back',
      onPress: () => (history.length > 1 ? navigate(-1) : navigate(`/notebooks/${notebookId}`)),
    },
    buttons: [
      {
        ...saveButton,
        primary: true,
        disabled: saving || attachUploading || (!isNew && !isDirty),
        onPress: handleSave,
      },
      {
        icon: Paperclip,
        label: 'Attach file',
        disabled: attachUploading,
        onPress: () => fileInputRef.current?.click(),
      },
    ],
    message: shownError,
  });

  if (isLoading) {
    return <NotePageSkeleton />;
  }

  return (
    <FormShell
      backTo={`/notebooks/${notebookId}`}
      error={shownError}
      errorInActionBar
      saving={isSaving}
      showSaveBar={isNew || isDirty}
      onSubmit={(e) => {
        e.preventDefault();
        handleSave();
      }}
      extraActions={
        <button
          type="button"
          className="btn btn-surface"
          onClick={() => fileInputRef.current?.click()}
          disabled={attachUploading}
        >
          <Paperclip size={16} strokeWidth={1.75} />
          <span style={{ marginLeft: 6 }}>Attach file</span>
        </button>
      }
    >
      <div className={styles.titleRow}>
        <SuggestedText
          mine={form.title}
          suggestion={fieldSuggestion('title')}
          className={styles.titleInput}
        >
          <input
            className={styles.titleInput}
            type="text"
            value={form.title}
            onChange={(e) => setForm((p) => ({ ...p, title: e.target.value }))}
            placeholder="Untitled note"
            autoFocus={isNew}
          />
        </SuggestedText>
        {!isNew && (
          <Menu
            onOpen={checkFlashcards}
            items={[{ label: flashcardsLabel, onClick: handleFlashcardsAction }]}
          />
        )}
      </div>

      <div className={styles.editor}>
        <MarkdownEditor
          value={form.content}
          onChange={(content) => setForm((p) => ({ ...p, content }))}
          headingLevels={[1, 2, 3]}
          placeholder="Start writing..."
        />
      </div>

      <input
        ref={fileInputRef}
        type="file"
        style={{ display: 'none' }}
        onChange={handleFileSelect}
      />

      <AttachmentsList
        attachments={attachments}
        uploading={attachUploading}
        uploadProgress={attachUploading ? uploadProgress : undefined}
        uploadingFileName={uploadingFileName}
        onRemove={handleDetach}
      />
    </FormShell>
  );
}

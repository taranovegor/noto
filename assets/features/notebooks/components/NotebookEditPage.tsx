import React, { useState, useMemo } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import {
  useGetNotebookQuery,
  useCreateNotebookMutation,
  useUpdateNotebookMutation,
} from '../store/api';
import { useDraftSave, useDraftRestore, useSaveTracking } from '../../../shared/hooks';
import { useActionBar } from '../../../layout/ActionBarContext';
import { FormShell, SuggestedText } from '../../../shared/components';
import { NOTEBOOK_DRAFT_KEY } from '../constants';
import { NotebookPageSkeleton } from './NotebookPageSkeleton';
import styles from './NotebookPage.module.css';

interface FormState {
  title: string;
  description: string;
  extractionInstructions: string;
}

const TEXT_FIELDS: ReadonlyArray<keyof FormState> = ['description', 'extractionInstructions'];

function normalizeForm(form: FormState): FormState {
  return {
    title: form.title.trim(),
    description: form.description.trim(),
    extractionInstructions: form.extractionInstructions.trim(),
  };
}

export function NotebookEditPage() {
  const { id: notebookId } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const isNew = !notebookId || notebookId === 'new';

  const {
    data: notebook,
    isLoading,
    error: loadError,
    refetch,
  } = useGetNotebookQuery(notebookId ?? '', { skip: isNew || !notebookId });

  const [createNotebook, { isLoading: isCreating }] = useCreateNotebookMutation();
  const [updateNotebook, { isLoading: isUpdating }] = useUpdateNotebookMutation();

  const [form, setForm] = useState<FormState>({
    title: '',
    description: '',
    extractionInstructions: '',
  });
  const [error, setError] = useState<string | null>(null);

  const saving = isCreating || isUpdating;
  const { restore, clear } = useDraftSave(NOTEBOOK_DRAFT_KEY, form, isNew);

  const server = useMemo(
    () =>
      notebook
        ? {
            title: notebook.title,
            description: notebook.description,
            extractionInstructions: notebook.extractionInstructions ?? '',
          }
        : null,
    [notebook],
  );
  const { isDirty, markSaved, save, saveButton, fieldSuggestion, isSaving } = useSaveTracking({
    form,
    setForm,
    server,
    serverVersion: notebook?.version,
    serverUpdatedAt: notebook?.updatedAt,
    textFields: TEXT_FIELDS,
    isNew,
    recordId: notebookId,
    draftPrefix: NOTEBOOK_DRAFT_KEY,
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
      const request = { ...body, extractionInstructions: body.extractionInstructions || null };
      if (isNew) {
        const created = await createNotebook(request).unwrap();
        clear();
        return `/notebooks/${created.id}`;
      }
      await updateNotebook({ id: notebookId, body: request, version }).unwrap();
      return `/notebooks/${notebookId}`;
    });
  };

  const shownError = error ?? (loadError ? 'Failed to load notebook' : null);

  useActionBar({
    backButton: {
      icon: ArrowLeft,
      label: 'Back',
      onPress: () => navigate(isNew ? '/notebooks' : `/notebooks/${notebookId}`),
    },
    buttons: [
      {
        ...saveButton,
        primary: true,
        disabled: saving || (!isNew && !isDirty),
        onPress: handleSave,
      },
    ],
    message: shownError,
  });

  if (isLoading) {
    return <NotebookPageSkeleton />;
  }

  return (
    <FormShell
      backTo={isNew ? '/notebooks' : `/notebooks/${notebookId}`}
      error={shownError}
      errorInActionBar
      saving={isSaving}
      showSaveBar={isNew || isDirty}
      onSubmit={(e) => {
        e.preventDefault();
        handleSave();
      }}
    >
      <div className={styles.form}>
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
            placeholder="Untitled notebook"
            autoFocus={isNew}
          />
        </SuggestedText>

        <textarea
          className={styles.descriptionInput}
          value={form.description}
          onChange={(e) => setForm((p) => ({ ...p, description: e.target.value }))}
          placeholder="Description..."
        />

        <label className={styles.fieldLabel}>
          Extraction instructions
          <textarea
            className={styles.instructionsInput}
            value={form.extractionInstructions}
            onChange={(e) => setForm((p) => ({ ...p, extractionInstructions: e.target.value }))}
            placeholder="Instructions for AI when extracting notes from files in this notebook..."
          />
        </label>
      </div>
    </FormShell>
  );
}

import React, { useState, useMemo } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft, Paperclip } from 'lucide-react';
import {
  useGetMemoQuery,
  useCreateMemoMutation,
  useUpdateMemoMutation,
  useAttachMemoAttachmentsMutation,
  useDetachMemoAttachmentMutation,
} from '../store/api';
import { useAttachmentUpload } from '../../attachments';
import { MarkdownEditor, FormShell, AttachmentsList } from '../../../shared/components';
import { useDraftSave, useDraftRestore, useSaveTracking } from '../../../shared/hooks';
import { useActionBar } from '../../../layout/ActionBarContext';
import { MEMO_DRAFT_KEY } from '../constants';
import { MemoPageSkeleton } from './MemoPageSkeleton';

interface FormState {
  content: string;
}

const TEXT_FIELDS: ReadonlyArray<keyof FormState> = ['content'];

function normalizeForm(form: FormState): FormState {
  return { content: form.content.trim() };
}

export function MemoPage() {
  const { id: memoId } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const isNew = !memoId || memoId === 'new';

  const {
    data: memo,
    isLoading,
    error: loadError,
    refetch,
  } = useGetMemoQuery(memoId ?? '', { skip: isNew || !memoId });

  const [createMemo, { isLoading: isCreating }] = useCreateMemoMutation();
  const [updateMemo, { isLoading: isUpdating }] = useUpdateMemoMutation();
  const [attachMemoAttachments] = useAttachMemoAttachmentsMutation();
  const [detachMemoAttachment] = useDetachMemoAttachmentMutation();

  const [form, setForm] = useState<FormState>({ content: isNew ? '# ' : '' });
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
    existingAttachments: memo?.attachments,
    onAttach: (attachmentId) =>
      attachMemoAttachments({ memoId: memoId!, attachments: [attachmentId] }).unwrap(),
    onDetach: (attachmentId) => detachMemoAttachment({ memoId: memoId!, attachmentId }).unwrap(),
    onError: setError,
  });

  const saving = isCreating || isUpdating;

  const { restore, clear } = useDraftSave(MEMO_DRAFT_KEY, form, isNew);

  const server = useMemo(() => (memo ? { content: memo.content } : null), [memo]);
  const { isDirty, markSaved, save, saveButton, isSaving } = useSaveTracking({
    form,
    setForm,
    server,
    serverVersion: memo?.version,
    serverUpdatedAt: memo?.updatedAt,
    textFields: TEXT_FIELDS,
    isNew,
    recordId: memoId,
    draftPrefix: MEMO_DRAFT_KEY,
    normalize: normalizeForm,
    saving,
    onError: setError,
    onConflict: refetch,
  });

  useDraftRestore(isNew, restore, setForm, markSaved);

  const handleSave = async () => {
    if (!form.content.trim()) {
      setError('Add content before saving');
      return;
    }

    await save(async (body, version) => {
      if (isNew) {
        const created = await createMemo({
          ...body,
          attachments: pendingAttachments.map((a) => a.id),
        }).unwrap();
        clear();
        return `/memos/${created.id}`;
      } else {
        await updateMemo({ id: memoId!, body, version }).unwrap();
      }
    });
  };

  const shownError = error ?? (loadError ? 'Failed to load memo' : null);

  useActionBar({
    backButton: {
      icon: ArrowLeft,
      label: 'Back',
      onPress: () => (history.length > 1 ? navigate(-1) : navigate('/memos')),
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
    return <MemoPageSkeleton />;
  }

  return (
    <FormShell
      backTo="/memos"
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
      <MarkdownEditor
        value={form.content}
        onChange={(content) => setForm((p) => ({ ...p, content }))}
        headingLevels={[1]}
        enforceFirstLineHeading
      />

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

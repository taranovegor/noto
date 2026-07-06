import { useState } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft, Check, X, Pencil, Trash } from 'lucide-react';
import {
  flashcardsApi,
  useGetPendingFlashcardsInfiniteQuery,
  useApproveFlashcardMutation,
  useRejectFlashcardMutation,
  useUpdateFlashcardMutation,
} from '../store/api';
import { useActionBar } from '../../../layout/ActionBarContext';
import { useAppDispatch } from '../../../shared/store/hooks';
import { useInfiniteScroll } from '../../../shared/hooks';
import { PageShell } from '../../../shared/components/PageShell';
import { ReviewCardsSkeleton } from './ReviewCardsSkeleton';
import { parseError } from '../../../shared/utils';
import { MathText } from './MathText';
import type { FlashcardResponseDto } from '../types';
import styles from './ReviewCardsPage.module.css';

export function ReviewCardsPage() {
  const { notebookId, id: noteId } = useParams<{ notebookId?: string; id?: string }>();
  const navigate = useNavigate();
  const dispatch = useAppDispatch();

  // Scoped mode (a single note) when the route carries note params; otherwise
  // this is the global "review everything pending approval" page.
  const isScoped = Boolean(notebookId && noteId);
  const backTo = isScoped ? `/notebooks/${notebookId}/notes/${noteId}` : '/flashcards';
  const backToList = () => navigate(backTo);

  const { data, isLoading, error, isFetchingNextPage, hasNextPage, fetchNextPage } =
    useGetPendingFlashcardsInfiniteQuery({ source: isScoped ? noteId : undefined });

  const cards = data?.pages.flatMap((page) => page.cards) ?? [];

  const { sentinelRef } = useInfiniteScroll(
    hasNextPage ?? false,
    isFetchingNextPage,
    fetchNextPage,
  );

  const [approveFlashcard] = useApproveFlashcardMutation();
  const [rejectFlashcard] = useRejectFlashcardMutation();
  const [updateFlashcard] = useUpdateFlashcardMutation();

  const [editing, setEditing] = useState<Record<string, { front: string; back: string }>>({});
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const startEdit = (id: string, front: string, back: string) =>
    setEditing((prev) => ({ ...prev, [id]: { front, back } }));

  const cancelEdit = (id: string) =>
    setEditing((prev) => {
      const next = { ...prev };
      delete next[id];
      return next;
    });

  // Keep/skip act immediately: approving or rejecting drops the card from the
  // pending list on the next refetch (both mutations invalidate Flashcards).
  const keep = async (card: FlashcardResponseDto) => {
    setActionError(null);
    setBusy(true);
    try {
      await approveFlashcard(card.id).unwrap();
    } catch (err) {
      setActionError(parseError(err).message || 'Failed to approve card');
    } finally {
      setBusy(false);
    }
  };

  const skip = async (card: FlashcardResponseDto) => {
    setActionError(null);
    setBusy(true);
    try {
      await rejectFlashcard(card.id).unwrap();
    } catch (err) {
      setActionError(parseError(err).message || 'Failed to discard card');
    } finally {
      setBusy(false);
    }
  };

  const saveEdit = async (id: string) => {
    const draft = editing[id];
    if (!draft) return;
    setActionError(null);
    setBusy(true);
    try {
      await updateFlashcard({ id, body: { front: draft.front, back: draft.back } }).unwrap();
      await approveFlashcard(id).unwrap();
      cancelEdit(id);
    } catch (err) {
      setActionError(parseError(err).message || 'Failed to save card');
    } finally {
      setBusy(false);
    }
  };

  // Discards every pending card, not just the pages already loaded: always read
  // offset 0 (deletions shift the list) until nothing is left.
  const discardAll = async () => {
    if (!cards || cards.length === 0) return;
    if (!window.confirm('Discard all proposed cards? This cannot be undone.')) return;
    setActionError(null);
    setBusy(true);
    try {
      for (;;) {
        const page = await dispatch(
          flashcardsApi.endpoints.getFlashcards.initiate(
            { approved: false, source: isScoped ? noteId : undefined, limit: 100, offset: 0 },
            { forceRefetch: true },
          ),
        ).unwrap();
        if (page.data.length === 0) break;
        for (const card of page.data) {
          await dispatch(flashcardsApi.endpoints.rejectFlashcard.initiate(card.id)).unwrap();
        }
      }
    } catch (err) {
      setActionError(parseError(err).message || 'Failed to discard');
    } finally {
      setBusy(false);
    }
  };

  useActionBar({
    backButton: { icon: ArrowLeft, label: 'Back', onPress: backToList },
    buttons: [
      {
        icon: Trash,
        label: 'Discard all',
        disabled: busy || !cards || cards.length === 0,
        onPress: () => void discardAll(),
      },
    ],
  });

  return (
    <PageShell title="Review flashcards" backTo={backTo}>
      {actionError && (
        <div className="error-message" role="alert">
          {actionError}
        </div>
      )}

      {isLoading ? (
        <div className={styles.cards}>
          <ReviewCardsSkeleton />
        </div>
      ) : error ? (
        <div className="error-message" role="alert">
          Failed to load proposed cards.
        </div>
      ) : !cards || cards.length === 0 ? (
        <div className="empty-state">
          <p>
            {isScoped
              ? 'No pending cards for this note. Generate some from the note first.'
              : 'No cards are pending approval right now.'}
          </p>
          <button className="btn" onClick={backToList}>
            {isScoped ? 'Back to note' : 'Back to flashcards'}
          </button>
        </div>
      ) : (
        <div className={styles.cards}>
          {cards.map((card) => {
            const edit = editing[card.id];
            const isEditing = !!edit;

            return (
              <article key={card.id} className={styles.card}>
                <div className={styles.faces}>
                  <div className={styles.face}>
                    <div className={styles.faceLabel}>Front</div>
                    {isEditing ? (
                      <textarea
                        className={styles.editArea}
                        value={edit.front}
                        onChange={(e) =>
                          setEditing((p) => ({
                            ...p,
                            [card.id]: { ...p[card.id], front: e.target.value },
                          }))
                        }
                        rows={3}
                      />
                    ) : (
                      <MathText className={styles.faceText} text={card.front} />
                    )}
                  </div>
                  <div className={styles.face}>
                    <div className={styles.faceLabel}>Back</div>
                    {isEditing ? (
                      <textarea
                        className={styles.editArea}
                        value={edit.back}
                        onChange={(e) =>
                          setEditing((p) => ({
                            ...p,
                            [card.id]: { ...p[card.id], back: e.target.value },
                          }))
                        }
                        rows={3}
                      />
                    ) : (
                      <MathText className={styles.faceText} text={card.back} />
                    )}
                  </div>
                </div>

                <div className={styles.cardFooter}>
                  <div className={styles.footerStatus}>
                    {isEditing && <span className={styles.editingTag}>Editing…</span>}
                  </div>

                  <div className={styles.footerActions}>
                    {isEditing ? (
                      <>
                        <button
                          className="btn-ghost"
                          onClick={() => cancelEdit(card.id)}
                          disabled={busy}
                        >
                          Cancel
                        </button>
                        <button
                          className={`btn btn-primary ${styles.smallBtn}`}
                          onClick={() => void saveEdit(card.id)}
                          disabled={busy}
                        >
                          Keep changes
                        </button>
                      </>
                    ) : (
                      <>
                        <button
                          className={`btn-ghost ${styles.iconAction}`}
                          onClick={() => void skip(card)}
                          disabled={busy}
                          aria-label="Skip"
                        >
                          <X size={14} strokeWidth={1.75} /> Skip
                        </button>
                        <button
                          className={`btn-ghost ${styles.iconAction}`}
                          onClick={() => startEdit(card.id, card.front, card.back)}
                          disabled={busy}
                          aria-label="Edit"
                        >
                          <Pencil size={13} strokeWidth={1.75} /> Edit
                        </button>
                        <button
                          className={`btn btn-surface ${styles.smallBtn}`}
                          onClick={() => void keep(card)}
                          disabled={busy}
                        >
                          <Check size={13} strokeWidth={2} /> Keep
                        </button>
                      </>
                    )}
                  </div>
                </div>
              </article>
            );
          })}

          {isFetchingNextPage && <ReviewCardsSkeleton count={2} />}

          <div ref={sentinelRef} className={styles.observerSentinel} />
        </div>
      )}
    </PageShell>
  );
}

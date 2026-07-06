import { useCallback } from 'react';
import { useNavigate } from 'react-router-dom';
import { GraduationCap, ArrowRight, Inbox } from 'lucide-react';
import { useActionBar } from '../../../layout/ActionBarContext';
import { PageShell } from '../../../shared/components/PageShell';
import { ListRow } from '../../../shared/components';
import { useAppDispatch } from '../../../shared/store/hooks';
import { useRealtimeEvents } from '../../../shared/websocket';
import { useGetNotebooksWithFlashcardsQuery } from '../../notebooks/store/api';
import { flashcardsApi, useGetDueQueueQuery, useGetFlashcardsQuery } from '../store/api';
import { FlashcardsListSkeleton } from './FlashcardsListSkeleton';
import styles from './FlashcardsListShell.module.css';

export function FlashcardsListShell() {
  const navigate = useNavigate();
  const dispatch = useAppDispatch();

  const { data: due, isLoading: dueLoading } = useGetDueQueueQuery();
  const { data: notebooks = [], isLoading: notebooksLoading } =
    useGetNotebooksWithFlashcardsQuery();

  const { data: pending, isLoading: pendingLoading } = useGetFlashcardsQuery({
    approved: false,
    limit: 1,
  });
  const pendingCount = pending?.pagination.total ?? 0;

  // Generation status changes (pending → processing → done/failed) are pushed
  // from the worker over Centrifugo, so no polling is needed.
  const refreshFlashcards = useCallback(() => {
    dispatch(flashcardsApi.util.invalidateTags(['Flashcards', 'FlashcardGenerations']));
  }, [dispatch]);

  useRealtimeEvents('flashcard_generations', {
    onCreated: refreshFlashcards,
    onUpdated: refreshFlashcards,
    onDeleted: refreshFlashcards,
  });

  const dueCount = due?.length ?? 0;
  const dueLabel = String(dueCount);

  const studyAll = () => navigate('/flashcards/study');
  const studyNotebook = (id: string, title: string) =>
    navigate(`/flashcards/study?notebook=${id}&title=${encodeURIComponent(title)}`);

  useActionBar({
    buttons: [
      {
        icon: GraduationCap,
        label: 'Study all due',
        primary: true,
        disabled: dueCount === 0,
        badge: dueCount > 0 ? dueLabel : null,
        onPress: studyAll,
      },
    ],
  });

  if (dueLoading || notebooksLoading || pendingLoading) {
    return (
      <PageShell title="Flashcards">
        <FlashcardsListSkeleton />
      </PageShell>
    );
  }

  return (
    <PageShell title="Flashcards">
      <button
        type="button"
        className={`${styles.hero} hide-on-mobile`}
        onClick={studyAll}
        disabled={dueCount === 0}
        aria-label="Study all due cards"
      >
        <div className={styles.heroIcon}>
          <GraduationCap size={18} strokeWidth={1.75} />
        </div>
        <div className={styles.heroBody}>
          <div className={styles.heroTitle}>
            {dueCount === 0
              ? 'Nothing due right now'
              : `${dueLabel} ${dueCount === 1 ? 'card' : 'cards'} due`}
          </div>
          {dueCount === 0 && (
            <div className={styles.heroSub}>
              Your queue is clear. Generate cards from a note to grow your decks.
            </div>
          )}
        </div>
        {dueCount > 0 && <ArrowRight size={18} strokeWidth={1.75} className={styles.heroArrow} />}
      </button>

      {pendingCount > 0 && (
        <button
          type="button"
          className={`${styles.hero} ${styles.heroSecondary}`}
          onClick={() => navigate('/flashcards/review')}
          aria-label="Review cards pending approval"
        >
          <div className={styles.heroIcon}>
            <Inbox size={16} strokeWidth={1.75} />
          </div>
          <div className={styles.heroBody}>
            <div className={styles.heroTitle}>{pendingCount} cards to review</div>
          </div>
          <ArrowRight size={16} strokeWidth={1.75} className={styles.heroArrow} />
        </button>
      )}

      <section className={styles.section}>
        <h2 className={styles.sectionTitle}>Decks</h2>

        {notebooks.length === 0 ? (
          <div className="empty-state">
            <p>
              Decks follow your notebooks. Open a note, generate flashcards, and the notebook shows
              up here as a deck you can study on its own.
            </p>
            <button className="btn" onClick={() => navigate('/notebooks')}>
              Go to notebooks
            </button>
          </div>
        ) : (
          <div className={styles.list} role="list">
            {notebooks.map((nb, i) => (
              <ListRow
                key={nb.id}
                title={nb.title}
                description={nb.description}
                last={i === notebooks.length - 1}
                onClick={() => studyNotebook(nb.id, nb.title)}
              />
            ))}
          </div>
        )}
      </section>
    </PageShell>
  );
}

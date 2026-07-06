import { useState, useEffect, useCallback } from 'react';
import { useSearchParams, useNavigate } from 'react-router-dom';
import { X } from 'lucide-react';
import { useGetDueQueueQuery, useReviewFlashcardMutation } from '../store/api';
import { RATING_OPTIONS, STATE_LABELS } from '../constants';
import type { FlashcardRating, FlashcardResponseDto } from '../types';
import { parseError } from '../../../shared/utils';
import { MathText } from './MathText';
import styles from './StudySessionPage.module.css';

export function StudySessionPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();

  const notebook = params.get('notebook') ?? undefined;
  const source = params.get('source') ?? undefined;
  const scopeTitle = params.get('title') ?? undefined;

  const { data, isLoading, error } = useGetDueQueueQuery(
    { notebook, source },
    { refetchOnMountOrArgChange: true },
  );

  const [reviewFlashcard] = useReviewFlashcardMutation();

  // Snapshot the queue once: the server list mutates as we grade, but a session
  // is a fixed run through the cards it started with.
  const [queue, setQueue] = useState<FlashcardResponseDto[] | null>(null);
  const [index, setIndex] = useState(0);
  const [revealed, setRevealed] = useState(false);
  const [grading, setGrading] = useState(false);
  const [tally, setTally] = useState<Record<FlashcardRating, number>>({ 1: 0, 2: 0, 3: 0, 4: 0 });
  const [reviewError, setReviewError] = useState<string | null>(null);

  useEffect(() => {
    if (data && queue === null) setQueue(data);
  }, [data, queue]);

  const current = queue?.[index];
  const done = queue !== null && index >= queue.length;
  const total = queue?.length ?? 0;

  const grade = useCallback(
    async (rating: FlashcardRating) => {
      if (!current || grading) return;
      setGrading(true);
      setReviewError(null);
      try {
        await reviewFlashcard({ id: current.id, body: { rating } }).unwrap();
        setTally((prev) => ({ ...prev, [rating]: prev[rating] + 1 }));
        setRevealed(false);
        setIndex((i) => i + 1);
      } catch (err) {
        setReviewError(parseError(err).message || 'Failed to save review');
      } finally {
        setGrading(false);
      }
    },
    [current, grading, reviewFlashcard],
  );

  // Keyboard: space reveals the answer, 1–4 grade it.
  useEffect(() => {
    if (done || !current) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.target instanceof HTMLTextAreaElement || e.target instanceof HTMLInputElement) return;
      if (!revealed && (e.code === 'Space' || e.key === 'Enter')) {
        e.preventDefault();
        setRevealed(true);
        return;
      }
      if (revealed && ['1', '2', '3', '4'].includes(e.key)) {
        e.preventDefault();
        void grade(Number(e.key) as FlashcardRating);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [revealed, done, current, grade]);

  const exit = () => navigate('/flashcards');

  const reviewed = tally[1] + tally[2] + tally[3] + tally[4];

  return (
    <div className={styles.screen}>
      <header className={styles.chrome}>
        <div className={styles.context}>
          {scopeTitle ? (
            <>
              Reviewing · <span className={styles.contextName}>{scopeTitle}</span>
            </>
          ) : (
            'Reviewing'
          )}
        </div>
        {!done && total > 0 && (
          <div className={styles.progress}>
            {Math.min(index + 1, total)} / {total}
          </div>
        )}
        <button className={styles.close} onClick={exit} aria-label="Close session">
          <X size={18} strokeWidth={1.75} />
        </button>
      </header>

      <main className={styles.stage}>
        {isLoading || queue === null ? (
          <div className={styles.centered}>
            <p className={styles.muted}>Loading your queue…</p>
          </div>
        ) : error ? (
          <div className={styles.centered}>
            <p className="error-message">Failed to load the study queue.</p>
          </div>
        ) : total === 0 ? (
          <div className={styles.centered}>
            <h2 className={styles.doneTitle}>All clear</h2>
            <p className={styles.muted}>Nothing due right now. Come back later.</p>
            <button className="btn" onClick={exit}>
              Back to flashcards
            </button>
          </div>
        ) : done ? (
          <div className={styles.summary}>
            <h2 className={styles.doneTitle}>All done</h2>
            <div className={styles.tally}>
              {RATING_OPTIONS.map((opt) => (
                <div key={opt.rating} className={styles.tallyItem}>
                  <div className={styles.tallyCount}>{tally[opt.rating]}</div>
                  <div className={styles.tallyLabel}>{opt.label}</div>
                </div>
              ))}
            </div>
            <p className={styles.muted}>
              {reviewed} {reviewed === 1 ? 'card' : 'cards'} reviewed this session.
            </p>
            <div className={styles.summaryActions}>
              <button className="btn" onClick={exit}>
                Back to flashcards
              </button>
            </div>
          </div>
        ) : current ? (
          <div className={styles.cardWrap}>
            <div className={styles.card}>
              <div className={styles.faceLabel}>
                Front
                <span className={styles.stateTag}>{STATE_LABELS[current.state]}</span>
              </div>
              <MathText className={styles.front} text={current.front} />

              {revealed && (
                <>
                  <div className={styles.divider} />
                  <div className={styles.faceLabel}>Back</div>
                  <MathText className={styles.back} text={current.back} />
                </>
              )}
            </div>

            {reviewError && (
              <div className="error-message" role="alert">
                {reviewError}
              </div>
            )}

            {!revealed ? (
              <button
                className={`btn btn-primary ${styles.showBtn}`}
                onClick={() => setRevealed(true)}
              >
                Show answer
              </button>
            ) : (
              <div className={styles.grades}>
                {RATING_OPTIONS.map((opt) => (
                  <button
                    key={opt.rating}
                    className={styles.grade}
                    onClick={() => void grade(opt.rating)}
                    disabled={grading}
                  >
                    <span className={styles.gradeLabel}>{opt.label}</span>
                    <span className={styles.gradeHint}>{opt.hint}</span>
                  </button>
                ))}
              </div>
            )}
          </div>
        ) : null}
      </main>
    </div>
  );
}

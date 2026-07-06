import { Skeleton, ListCardSkeleton } from '../../../shared/components';
import styles from './FlashcardsListShell.module.css';

export function FlashcardsListSkeleton() {
  return (
    <div aria-hidden="true">
      <Skeleton
        className={`${styles.hero} hide-on-mobile`}
        style={{ height: 60, border: 'none' }}
      />
      <Skeleton
        className={`${styles.hero} ${styles.heroSecondary}`}
        style={{ height: 44, border: 'none', backgroundColor: 'var(--color-surface)' }}
      />
      <Skeleton tiny style={{ height: 14, width: 60, marginBottom: 12 }} />
      <div className={styles.list}>
        <ListCardSkeleton count={4} showDate={false} />
      </div>
    </div>
  );
}

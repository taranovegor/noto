import { Skeleton } from '../../../shared/components';
import styles from './ReviewCardsPage.module.css';

interface ReviewCardsSkeletonProps {
  count?: number;
}

export function ReviewCardsSkeleton({ count = 4 }: ReviewCardsSkeletonProps) {
  return (
    <>
      {Array.from({ length: count }).map((_, i) => (
        <div key={i} className={styles.card} aria-hidden="true">
          <div className={styles.faces}>
            <div className={styles.face}>
              <Skeleton tiny style={{ width: 40, marginBottom: 12 }} />
              <Skeleton style={{ height: 14, width: '88%' }} />
              <Skeleton style={{ height: 14, width: '64%', marginTop: 6 }} />
            </div>
            <div className={styles.face}>
              <Skeleton tiny style={{ width: 40, marginBottom: 12 }} />
              <Skeleton style={{ height: 14, width: '76%' }} />
            </div>
          </div>
          <div className={styles.cardFooter}>
            <Skeleton tiny style={{ width: 64 }} />
            <Skeleton tiny style={{ width: 160 }} />
          </div>
        </div>
      ))}
    </>
  );
}

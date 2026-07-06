import type { ReactNode } from 'react';
import { BackButton } from './BackButton';
import { useBackNavigation } from '../hooks';
import styles from './PageShell.module.css';

interface PageShellProps {
  title: string;
  children: ReactNode;
  actions?: ReactNode;
  className?: string;
  padBottom?: boolean;
  backTo?: string;
}

export function PageShell({
  title,
  children,
  actions,
  className,
  padBottom = true,
  backTo,
}: PageShellProps) {
  const shellClass = [styles.shell, className, !padBottom ? styles.noPadBottom : null]
    .filter(Boolean)
    .join(' ');
  const goBack = useBackNavigation(backTo ?? '');

  return (
    <div className={shellClass}>
      {backTo && <BackButton onClick={goBack} />}
      <div className={styles.header}>
        <h1 className={styles.title}>{title}</h1>
        {actions && <div className={styles.actions}>{actions}</div>}
      </div>
      {children}
    </div>
  );
}

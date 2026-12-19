import styles from './AccessDeniedPage.module.css';

export function LoadErrorPage() {
  return (
    <div className={styles.wrap}>
      <div className={styles.card}>
        <h1 className={styles.title}>Could not load Noto</h1>
        <p className={styles.message}>
          The server did not answer. Check your connection and try again.
        </p>
        <button className={styles.reloadBtn} onClick={() => window.location.reload()}>
          Reload
        </button>
      </div>
    </div>
  );
}

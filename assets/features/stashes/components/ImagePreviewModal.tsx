import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Loader2 } from 'lucide-react';
import styles from './ImagePreviewModal.module.css';

interface ImagePreviewModalProps {
  filename: string;
  src: string | undefined;
  loading: boolean;
  onClose: () => void;
}

export function ImagePreviewModal({ filename, src, loading, onClose }: ImagePreviewModalProps) {
  const overlayRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    overlayRef.current?.focus();
  }, []);

  const handleOverlayClick = (e: React.MouseEvent<HTMLDivElement>) => {
    if (e.target === e.currentTarget) onClose();
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    if (e.key === 'Escape') onClose();
  };

  return createPortal(
    <div
      ref={overlayRef}
      className={styles.overlay}
      onClick={handleOverlayClick}
      onKeyDown={handleKeyDown}
      role="dialog"
      aria-modal="true"
      aria-label={filename}
      tabIndex={-1}
    >
      {loading || !src ? (
        <Loader2 size={24} strokeWidth={1.75} className={styles.spinner} />
      ) : (
        <img src={src} alt={filename} className={styles.image} />
      )}
    </div>,
    document.body,
  );
}

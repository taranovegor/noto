import { Monitor, Sun, Moon, Droplet } from 'lucide-react';
import { useIconVariant, type IconVariant } from '../../../shared/hooks';
import styles from './ThemeSelect.module.css';

const OPTIONS: { value: IconVariant; label: string; icon: typeof Monitor }[] = [
  { value: 'system', label: 'System', icon: Monitor },
  { value: 'light', label: 'Light', icon: Sun },
  { value: 'dark', label: 'Dark', icon: Moon },
  { value: 'tinted', label: 'Tinted', icon: Droplet },
];

export function IconVariantSelect() {
  const { variant, setVariant } = useIconVariant();

  return (
    <div className={styles.group} role="radiogroup" aria-label="iOS home screen icon">
      {OPTIONS.map(({ value, label, icon: Icon }) => {
        const active = variant === value;
        return (
          <button
            key={value}
            type="button"
            role="radio"
            aria-checked={active}
            className={`${styles.option} ${active ? styles.active : ''}`}
            onClick={() => setVariant(value)}
          >
            <Icon size={13} strokeWidth={1.75} />
            {label}
          </button>
        );
      })}
    </div>
  );
}

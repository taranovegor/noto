import { Monitor, Sun, Moon } from 'lucide-react';
import { useThemePreference } from '../../../layout/ThemeContext';
import type { ThemePreference } from '../../../shared/hooks';
import styles from './ThemeSelect.module.css';

const OPTIONS: { value: ThemePreference; label: string; icon: typeof Monitor }[] = [
  { value: 'system', label: 'System', icon: Monitor },
  { value: 'light', label: 'Light', icon: Sun },
  { value: 'dark', label: 'Dark', icon: Moon },
];

export function ThemeSelect() {
  const { theme, setTheme } = useThemePreference();

  return (
    <div className={styles.group} role="radiogroup" aria-label="Theme">
      {OPTIONS.map(({ value, label, icon: Icon }) => {
        const active = theme === value;
        return (
          <button
            key={value}
            type="button"
            role="radio"
            aria-checked={active}
            className={`${styles.option} ${active ? styles.active : ''}`}
            onClick={() => setTheme(value)}
          >
            <Icon size={13} strokeWidth={1.75} />
            {label}
          </button>
        );
      })}
    </div>
  );
}

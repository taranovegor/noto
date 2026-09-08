import { createContext, useContext } from 'react';
import type { ThemePreference } from '../shared/hooks';

export const ThemeContext = createContext<{
  theme: ThemePreference;
  setTheme: (theme: ThemePreference) => void;
}>({ theme: 'system', setTheme: () => {} });

export function useThemePreference() {
  return useContext(ThemeContext);
}

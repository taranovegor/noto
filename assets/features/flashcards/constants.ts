import type { FlashcardRating, FlashcardStateValue } from './types';

export const FLASHCARDS_ROUTE = '/flashcards';
export const FLASHCARDS_STUDY_ROUTE = '/flashcards/study';

export const STATE_LABELS: Record<FlashcardStateValue, string> = {
  0: 'New',
  1: 'Learning',
  2: 'Review',
  3: 'Relearning',
};

export interface RatingOption {
  rating: FlashcardRating;
  label: string;
  // Qualitative hint — the backend does not expose an interval preview yet, so
  // we cannot print "4 days" on the button. See docs/flashcards-impl-review.md.
  hint: string;
}

export const RATING_OPTIONS: RatingOption[] = [
  { rating: 1, label: 'Again', hint: 'Reset' },
  { rating: 2, label: 'Hard', hint: 'Sooner' },
  { rating: 3, label: 'Good', hint: 'On track' },
  { rating: 4, label: 'Easy', hint: 'Later' },
];

// FSRS state, serialized by the backend as the enum's int backing value.
export type FlashcardStateValue = 0 | 1 | 2 | 3;

export interface FlashcardResponseDto {
  id: string;
  front: string;
  back: string;
  approved: boolean;
  due: string;
  state: FlashcardStateValue;
  reps: number;
  lapses: number;
  retrievability: number | null;
  createdAt: string;
  // Present only on the single-card endpoint (flashcard:read group).
  stability?: number;
  difficulty?: number;
  scheduledDays?: number;
  lastReview?: string | null;
}

export type FlashcardGenerationStatus = 'pending' | 'processing' | 'done' | 'failed';

export interface FlashcardGenerationResponseDto {
  id: string;
  status: FlashcardGenerationStatus;
  instructions: string | null;
  generatedCount: number;
  startedAt: string | null;
  finishedAt: string | null;
  errorMessage: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface GenerateFlashcardsDto {
  sourceId: string;
  instructions?: string | null;
}

// 1 = Again, 2 = Hard, 3 = Good, 4 = Easy.
export type FlashcardRating = 1 | 2 | 3 | 4;

export interface ReviewFlashcardDto {
  rating: FlashcardRating;
}

export interface UpdateFlashcardDto {
  front?: string | null;
  back?: string | null;
}

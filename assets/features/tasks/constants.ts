import { TaskPriority } from './types';
import { ColorOption } from '../../shared/types';

export const PRIORITY_OPTIONS: ColorOption<TaskPriority>[] = [
  { value: 'low', label: 'Low', bg: 'var(--green-100)', text: 'var(--green-700)' },
  { value: 'medium', label: 'Medium', bg: 'var(--amber-100)', text: 'var(--amber-700)' },
  { value: 'high', label: 'High', bg: 'var(--red-100)', text: 'var(--red-700)' },
];

// The button offers the action while the task is open and shows the state once it is completed.
export const COMPLETE_OPTIONS: ColorOption<'completed'>[] = [
  { value: 'completed', label: 'Complete', bg: 'var(--green-100)', text: 'var(--green-700)' },
];
export const COMPLETED_OPTIONS: ColorOption<'completed'>[] = [
  { value: 'completed', label: 'Completed', bg: 'var(--green-100)', text: 'var(--green-700)' },
];

export const PRIORITY_LABEL_MAP = new Map(PRIORITY_OPTIONS.map((o) => [o.value, o.label]));

export const TASK_DRAFT_KEY = 'taskDraft';

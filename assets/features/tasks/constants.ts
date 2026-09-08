import { TaskStatus, TaskPriority } from './types';
import { ColorOption } from '../../shared/types';

export const STATUS_OPTIONS: ColorOption<TaskStatus>[] = [
  { value: 'backlog', label: 'Backlog', bg: 'var(--red-100)', text: 'var(--red-700)' },
  { value: 'in_progress', label: 'In Progress', bg: 'var(--blue-100)', text: 'var(--blue-700)' },
  { value: 'done', label: 'Done', bg: 'var(--green-100)', text: 'var(--green-700)' },
];

export const PRIORITY_OPTIONS: ColorOption<TaskPriority>[] = [
  { value: 'low', label: 'Low', bg: 'var(--green-100)', text: 'var(--green-700)' },
  { value: 'medium', label: 'Medium', bg: 'var(--amber-100)', text: 'var(--amber-700)' },
  { value: 'high', label: 'High', bg: 'var(--red-100)', text: 'var(--red-700)' },
];

export const STATUS_LABEL_MAP = new Map(STATUS_OPTIONS.map((o) => [o.value, o.label]));
export const PRIORITY_LABEL_MAP = new Map(PRIORITY_OPTIONS.map((o) => [o.value, o.label]));

export const TASK_DRAFT_KEY = 'taskDraft';

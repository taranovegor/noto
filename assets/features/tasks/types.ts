import type { AttachmentResponseDto } from '../attachments';

export type TaskPriority = 'low' | 'medium' | 'high';

export interface TaskResponseDto {
  id: string;
  projectId?: string | null;
  code?: string | null;
  name: string;
  completedAt?: string | null;
  priority?: TaskPriority | null;
  deadline?: string | null;
  note?: string | null;
  attachments?: AttachmentResponseDto[] | null;
  createdAt: string;
  updatedAt: string;
  version: number;
}

export interface CreateTaskDto {
  projectId?: string | null;
  name: string;
  completed?: boolean;
  priority?: TaskPriority | null;
  deadline?: string | null;
  note?: string;
  attachments?: string[] | null;
}

export interface UpdateTaskDto {
  projectId?: string | null;
  name?: string | null;
  completed?: boolean | null;
  priority?: TaskPriority | null;
  deadline?: string | null;
  note?: string | null;
}

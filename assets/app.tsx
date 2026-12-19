import '@vitejs/plugin-react/preamble';
import React, { Suspense, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { createBrowserRouter, Navigate, RouterProvider } from 'react-router-dom';
import { Provider } from 'react-redux';
import { useAppDispatch } from './shared/store/hooks';
import {
  setUser,
  setIsInitialized,
  setIsLoading,
  setError,
  setCentrifugoConfig,
  setIsUnreachable,
} from './shared/store/authSlice';
import { useAuth } from './features/auth/hooks/useAuth';
import { App } from './layout/App';
import { ProtectedRoute } from './shared/components/ProtectedRoute';
import { RouteErrorBoundary } from './shared/components/RouteErrorBoundary';
import { CentrifugoProvider } from './shared/websocket';
import { TasksListShell } from './features/tasks/components/TasksListShell';
import { MemosListShell } from './features/memos/components/MemosListShell';
import { NotebooksListShell } from './features/notebooks/components/NotebooksListShell';
import { StashesListShell } from './features/stashes/components/StashesListShell';
import { SettingsPage } from './features/settings/components/SettingsPage';
import { TaskPageSkeleton } from './features/tasks/components/TaskPageSkeleton';
import { MemoPageSkeleton } from './features/memos/components/MemoPageSkeleton';
import { NotebookPageSkeleton } from './features/notebooks/components/NotebookPageSkeleton';
import { NotePageSkeleton } from './features/notebooks/components/NotePageSkeleton';
import { ExtractNotePageSkeleton } from './features/notebooks/components/ExtractNotePageSkeleton';
import { TASKS_ROUTE } from './features/auth';
import { authApi } from './features/auth/store/api';
import { usePushSource } from './features/pushes';
import { store } from './shared/store';
import { isSessionExpired } from './shared/utils';

const TaskPage = React.lazy(() =>
  import('./features/tasks/components/TaskPage').then((m) => ({ default: m.TaskPage })),
);
const MemoPage = React.lazy(() =>
  import('./features/memos/components/MemoPage').then((m) => ({ default: m.MemoPage })),
);
const NotebookPage = React.lazy(() =>
  import('./features/notebooks/components/NotebookPage').then((m) => ({ default: m.NotebookPage })),
);
const NotebookEditPage = React.lazy(() =>
  import('./features/notebooks/components/NotebookEditPage').then((m) => ({
    default: m.NotebookEditPage,
  })),
);
const NotePage = React.lazy(() =>
  import('./features/notebooks/components/NotePage').then((m) => ({ default: m.NotePage })),
);
const ExtractNotePage = React.lazy(() =>
  import('./features/notebooks/components/ExtractNotePage').then((m) => ({
    default: m.ExtractNotePage,
  })),
);
const RefsPage = React.lazy(() =>
  import('./features/refs/RefsPage').then((m) => ({ default: m.RefsPage })),
);
const FlashcardsListShell = React.lazy(() =>
  import('./features/flashcards').then((m) => ({ default: m.FlashcardsListShell })),
);
const StudySessionPage = React.lazy(() =>
  import('./features/flashcards').then((m) => ({ default: m.StudySessionPage })),
);
const ReviewCardsPage = React.lazy(() =>
  import('./features/flashcards').then((m) => ({ default: m.ReviewCardsPage })),
);

/** Pauses before each repeat of the current user request, in ms. */
const USER_RETRY_DELAYS = [1000, 3000];

/**
 * True for errors where the server gave no answer about the user: a lost network,
 * a timeout, a server error or an expired session that a reload did not fix.
 */
function isUnreachableError(err: unknown): boolean {
  if (isSessionExpired(err)) return true;

  const status = (err as { status?: unknown } | null)?.status;

  return (
    status === 'FETCH_ERROR' ||
    status === 'TIMEOUT_ERROR' ||
    (typeof status === 'number' && status >= 500)
  );
}

// Auth initializer component - runs on app mount
function AuthInitializer() {
  const dispatch = useAppDispatch();
  const { isInitialized } = useAuth();

  useEffect(() => {
    // A short network failure must not look like a missing account, so the request repeats.
    const fetchCurrentUser = async () => {
      for (let attempt = 0; ; attempt++) {
        try {
          return await dispatch(
            authApi.endpoints.getCurrentUser.initiate(undefined, {
              forceRefetch: true,
              subscribe: false,
            }),
          ).unwrap();
        } catch (error) {
          const delay = USER_RETRY_DELAYS[attempt];
          if (delay === undefined || isSessionExpired(error) || !isUnreachableError(error)) {
            throw error;
          }
          await new Promise((resolve) => setTimeout(resolve, delay));
        }
      }
    };

    const initAuth = async () => {
      dispatch(setIsLoading(true));

      try {
        const user = await fetchCurrentUser();
        dispatch(setUser(user));

        try {
          const centrifugo = await dispatch(
            authApi.endpoints.getCentrifugoConnection.initiate(),
          ).unwrap();
          dispatch(setCentrifugoConfig(centrifugo));
        } catch (error) {
          console.error('Failed to fetch Centrifugo connection:', error);
        }
      } catch (error) {
        console.error('Failed to fetch user:', error);
        dispatch(setError('Failed to fetch user'));
        dispatch(setIsUnreachable(isUnreachableError(error)));
      } finally {
        dispatch(setIsLoading(false));
        dispatch(setIsInitialized(true));
      }
    };

    if (!isInitialized) {
      void initAuth();
    }
  }, [dispatch, isInitialized]);

  return null;
}

function PushSourceInitializer() {
  usePushSource();

  return null;
}

const router = createBrowserRouter([
  {
    element: (
      <>
        <AuthInitializer />
        <PushSourceInitializer />
        <ProtectedRoute>
          <CentrifugoProvider>
            <App />
          </CentrifugoProvider>
        </ProtectedRoute>
      </>
    ),
    errorElement: <RouteErrorBoundary />,
    children: [
      { index: true, element: <Navigate to={TASKS_ROUTE} replace /> },
      {
        path: 'tasks',
        element: <TasksListShell />,
      },
      {
        path: 'tasks/:id',
        element: (
          <Suspense fallback={<TaskPageSkeleton />}>
            <TaskPage />
          </Suspense>
        ),
      },
      {
        path: 'memos',
        element: <MemosListShell />,
      },
      {
        path: 'memos/:id',
        element: (
          <Suspense fallback={<MemoPageSkeleton />}>
            <MemoPage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks',
        element: <NotebooksListShell />,
      },
      {
        path: 'notebooks/new',
        element: (
          <Suspense fallback={<NotebookPageSkeleton />}>
            <NotebookEditPage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks/:id',
        element: (
          <Suspense fallback={<NotebookPageSkeleton />}>
            <NotebookPage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks/:id/edit',
        element: (
          <Suspense fallback={<NotebookPageSkeleton />}>
            <NotebookEditPage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks/:notebookId/extract',
        element: (
          <Suspense fallback={<ExtractNotePageSkeleton />}>
            <ExtractNotePage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks/:notebookId/notes/:id',
        element: (
          <Suspense fallback={<NotePageSkeleton />}>
            <NotePage />
          </Suspense>
        ),
      },
      {
        path: 'notebooks/:notebookId/notes/:id/flashcards',
        element: (
          <Suspense fallback={null}>
            <ReviewCardsPage />
          </Suspense>
        ),
      },
      {
        path: 'flashcards',
        element: (
          <Suspense fallback={null}>
            <FlashcardsListShell />
          </Suspense>
        ),
      },
      {
        path: 'flashcards/review',
        element: (
          <Suspense fallback={null}>
            <ReviewCardsPage />
          </Suspense>
        ),
      },
      {
        path: 'flashcards/study',
        element: (
          <Suspense fallback={null}>
            <StudySessionPage />
          </Suspense>
        ),
      },
      {
        path: 'refs/:id',
        element: (
          <Suspense fallback={null}>
            <RefsPage />
          </Suspense>
        ),
      },
      {
        path: 'stashes',
        element: <StashesListShell />,
      },
      {
        path: 'settings',
        element: <SettingsPage />,
      },
    ],
  },
]);

const container = document.getElementById('app')!;
// Reuse existing root on HMR to avoid React 18 double-createRoot warning
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const reactRoot = (container as any).__r ?? ((container as any).__r = createRoot(container));

reactRoot.render(
  <Provider store={store}>
    <RouterProvider router={router} />
  </Provider>,
);

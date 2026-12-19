import { createApi, fetchBaseQuery } from '@reduxjs/toolkit/query/react';
import type { BaseQueryFn, FetchArgs, FetchBaseQueryError } from '@reduxjs/toolkit/query/react';
import { isRedirectedToLogin, reloadToLogin, SESSION_EXPIRED } from '../utils/session';

const fetchQuery = fetchBaseQuery({
  baseUrl: '/api',
  prepareHeaders: (headers, { getState }) => {
    const state = getState() as { push: { sourceChecksum: string | null } };
    if (state.push?.sourceChecksum) {
      headers.set('X-Push-Source', state.push.sourceChecksum);
    }
    return headers;
  },
  timeout: 15000,
});

/**
 * Turns a request that failed on an expired Cloudflare Access session into a
 * SESSION_EXPIRED error and reloads the page to send the user to the login page.
 */
const baseQuery: BaseQueryFn<string | FetchArgs, unknown, FetchBaseQueryError> = async (
  args,
  queryApi,
  extraOptions,
) => {
  const result = await fetchQuery(args, queryApi, extraOptions);

  if (result.error?.status === 'FETCH_ERROR' && (await isRedirectedToLogin())) {
    reloadToLogin();
    return { error: { status: 'CUSTOM_ERROR', error: SESSION_EXPIRED } };
  }

  return result;
};

export const api = createApi({
  reducerPath: 'api',
  baseQuery,
  tagTypes: [
    'Tasks',
    'Memos',
    'Projects',
    'Stashes',
    'Attachments',
    'Pushes',
    'Notebooks',
    'Notes',
    'Flashcards',
    'FlashcardGenerations',
  ],
  endpoints: () => ({}),
});

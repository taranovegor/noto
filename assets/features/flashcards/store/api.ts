import { api } from '../../../shared/store/api';
import type { ListResponse } from '../../../shared/types/api';
import type {
  FlashcardResponseDto,
  FlashcardGenerationResponseDto,
  GenerateFlashcardsDto,
  ReviewFlashcardDto,
  UpdateFlashcardDto,
} from '../types';

interface DueQueueArgs {
  source?: string;
  notebook?: string;
}

interface FlashcardsListArgs {
  approved?: boolean;
  source?: string;
  limit?: number;
  offset?: number;
}

interface PendingFlashcardsArgs {
  source?: string;
}

const flashcardsApi = api.injectEndpoints({
  endpoints: (builder) => ({
    getDueQueue: builder.query<FlashcardResponseDto[], DueQueueArgs | void>({
      query: (arg) => {
        const params = new URLSearchParams();
        if (arg?.source) params.set('filter[source]', arg.source);
        if (arg?.notebook) params.set('filter[notebook]', arg.notebook);
        const qs = params.toString();
        return `/flashcards/due${qs ? `?${qs}` : ''}`;
      },
      providesTags: ['Flashcards'],
    }),

    getFlashcards: builder.query<ListResponse<FlashcardResponseDto>, FlashcardsListArgs | void>({
      query: (arg) => {
        const params = new URLSearchParams();
        if (arg?.approved !== undefined) params.set('filter[approved]', String(arg.approved));
        if (arg?.source) params.set('filter[source]', arg.source);
        params.set('sort', '-createdAt');
        params.set('limit', String(arg?.limit ?? 100));
        if (arg?.offset) params.set('offset', String(arg.offset));
        return `/flashcards?${params.toString()}`;
      },
      providesTags: ['Flashcards'],
    }),

    getPendingFlashcards: builder.infiniteQuery<
      { cards: FlashcardResponseDto[]; total: number },
      PendingFlashcardsArgs,
      number
    >({
      infiniteQueryOptions: {
        initialPageParam: 0,
        getNextPageParam: (lastPage, _allPages, lastPageParam) => {
          const nextOffset = lastPageParam + lastPage.cards.length;

          return 0 === lastPage.cards.length || nextOffset >= lastPage.total
            ? undefined
            : nextOffset;
        },
      },
      query: ({ queryArg, pageParam: offset }) => {
        const params = new URLSearchParams();
        params.set('filter[approved]', 'false');
        params.set('sort', '-createdAt');
        params.set('offset', String(offset));
        if (queryArg.source) params.set('filter[source]', queryArg.source);
        return `/flashcards?${params.toString()}`;
      },
      transformResponse: (res: ListResponse<FlashcardResponseDto>) => ({
        cards: res.data,
        total: res.pagination.total,
      }),
      providesTags: ['Flashcards'],
    }),

    generateFlashcards: builder.mutation<FlashcardGenerationResponseDto, GenerateFlashcardsDto>({
      query: (body) => ({ url: '/flashcards/generate', method: 'POST', body }),
      invalidatesTags: ['FlashcardGenerations'],
    }),

    reviewFlashcard: builder.mutation<
      FlashcardResponseDto,
      { id: string; body: ReviewFlashcardDto }
    >({
      query: ({ id, body }) => ({ url: `/flashcards/${id}/review`, method: 'POST', body }),
      invalidatesTags: ['Flashcards'],
    }),

    approveFlashcard: builder.mutation<FlashcardResponseDto, string>({
      query: (id) => ({ url: `/flashcards/${id}/approve`, method: 'POST' }),
      invalidatesTags: ['Flashcards'],
    }),

    rejectFlashcard: builder.mutation<void, string>({
      query: (id) => ({ url: `/flashcards/${id}/reject`, method: 'POST' }),
      invalidatesTags: ['Flashcards'],
    }),

    updateFlashcard: builder.mutation<
      FlashcardResponseDto,
      { id: string; body: UpdateFlashcardDto }
    >({
      query: ({ id, body }) => ({ url: `/flashcards/${id}`, method: 'PATCH', body }),
    }),
  }),
});

export const {
  useGetDueQueueQuery,
  useGetFlashcardsQuery,
  useLazyGetFlashcardsQuery,
  useGetPendingFlashcardsInfiniteQuery,
  useGenerateFlashcardsMutation,
  useReviewFlashcardMutation,
  useApproveFlashcardMutation,
  useRejectFlashcardMutation,
  useUpdateFlashcardMutation,
} = flashcardsApi;

export { flashcardsApi };

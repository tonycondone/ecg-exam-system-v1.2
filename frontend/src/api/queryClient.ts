import { QueryClient } from '@tanstack/react-query';

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      // Sensitive admin/candidate data (question bank, user records, exam
      // results) should be garbage-collected promptly after the last
      // consumer unmounts or the user logs out. The default of ~5 minutes
      // is too long for shared-browser scenarios (training centres,
      // classrooms).
      gcTime: 60_000,
      retry: 1,
      refetchOnWindowFocus: false,
      staleTime: 30_000,
    },
    mutations: {
      retry: 0,
    },
  },
});

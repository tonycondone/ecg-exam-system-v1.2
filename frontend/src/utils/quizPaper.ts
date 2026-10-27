import type { DrawCounts } from '@/types';

/**
 * How many questions two candidates' papers share, on average, when each
 * paper takes counts[level] of the available[level] approved questions of
 * each difficulty: two random draws of k from n share k * k / n.
 */
export function expectedShared(counts: DrawCounts, available: DrawCounts): number {
  return (['easy', 'medium', 'hard'] as const).reduce(
    (sum, level) => (available[level] > 0 ? sum + (counts[level] * counts[level]) / available[level] : sum),
    0,
  );
}

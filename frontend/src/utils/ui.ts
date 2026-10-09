/**
 * Shared presentational helpers. Extracted so pages stop repeating the same
 * class strings and truncation logic (which had already drifted apart).
 */

/** Standard styled input/select/textarea class shared by every form. */
export const inputClassName =
  'rounded-md border border-gray-300 px-3 py-2 text-sm';

/** Standard page heading class shared by every list/editor page. */
export const pageTitleClassName = 'text-2xl font-bold text-gray-900';

/**
 * Truncates long question text for table cells. Duplicated (drifting) in
 * QuestionsListPage and ApprovalQueuePage before being centralised here.
 */
export function truncateText(text: string | null | undefined, maxLen = 80): string {
  if (!text) return '';
  return text.length > maxLen ? `${text.slice(0, maxLen)}…` : text;
}

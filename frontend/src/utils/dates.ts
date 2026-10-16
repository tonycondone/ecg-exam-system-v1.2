const startOfDay = (date: Date) =>
  new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();

const time = (date: Date) =>
  date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

/**
 * "Today, 09:14", "Yesterday, 17:02", otherwise "3 October 2026" (with
 * "at 09:14" when withTime is set). "Never" for a missing date.
 */
export function formatDate(iso?: string | null, withTime = false): string {
  if (!iso) return 'Never';
  const date = new Date(iso);
  const daysAgo = Math.round((startOfDay(new Date()) - startOfDay(date)) / 86_400_000);
  if (daysAgo === 0) return `Today, ${time(date)}`;
  if (daysAgo === 1) return `Yesterday, ${time(date)}`;
  const day = date.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
  return withTime ? `${day} at ${time(date)}` : day;
}

/** Compact stamp for activity rows: a time today, otherwise "12 Oct". */
export function shortStamp(iso: string): string {
  const date = new Date(iso);
  return startOfDay(date) === startOfDay(new Date())
    ? time(date)
    : date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
}

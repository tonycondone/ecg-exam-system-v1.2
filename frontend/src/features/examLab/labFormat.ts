/** Times and labels for the Exam lab pages. */

/** "14:30" */
export const clock = (iso: string) =>
  new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

/** "Today, 14:00", "Tomorrow, 09:00", otherwise "12 Nov 2026, 09:00". */
export function dayAndTime(iso: string): string {
  const date = new Date(iso);
  const days = Math.round(
    (new Date(date).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) / 86_400_000,
  );
  if (days === 0) return `Today, ${clock(iso)}`;
  if (days === 1) return `Tomorrow, ${clock(iso)}`;
  return `${date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}, ${clock(iso)}`;
}

/** Minutes until a time, as "18 min", "3 h 18 min" or "2 days". */
export function untilLabel(iso: string): string {
  const minutes = Math.max(0, Math.round((new Date(iso).getTime() - Date.now()) / 60_000));
  if (minutes < 60) return `${minutes} min`;
  if (minutes < 24 * 60)
    return `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
  const days = Math.round(minutes / (24 * 60));
  return days === 1 ? '1 day' : `${days} days`;
}

/** "Tuesday 10 November" */
export const todayLabel = () =>
  new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });

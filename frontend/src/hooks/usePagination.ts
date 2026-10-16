import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

interface Options {
  /** Height of one row in pixels (a little generous, so a full page never needs scrolling). */
  rowHeight: number;
  /** Space below the list's top that isn't rows: column headings, the pager, page padding. */
  reserve?: number;
  min?: number;
  max?: number;
  /** When any of these change (a filter, a search, a tab), go back to page 1. */
  resetOn?: unknown[];
}

const fit = (available: number, rowHeight: number, min: number, max: number) =>
  Math.max(min, Math.min(max, Math.floor(available / rowHeight)));

/**
 * Pages a list so it fits the screen: the page size is however many rows fit
 * between the top of the list and the bottom of the window. It is measured
 * once laid out and again when the window is resized; the current page
 * shifts so the rows you were looking at stay on screen.
 *
 * Attach `listRef` to the <div> the rows start in (around the table or list box).
 */
export function usePagination({ rowHeight, reserve = 120, min = 5, max = 50, resetOn = [] }: Options) {
  // A callback ref: lists that appear after loading are measured as soon as they mount.
  const [element, listRef] = useState<HTMLDivElement | null>(null);
  // A first guess before layout (most lists start ~260px down the page).
  const [pageSize, setPageSize] = useState(() =>
    fit(typeof window === 'undefined' ? 600 : window.innerHeight - 260 - reserve, rowHeight, min, max),
  );
  const [page, setPage] = useState(1);
  const sizeRef = useRef(pageSize);

  const measure = useCallback(() => {
    if (!element) return;
    // Position in the document, so measuring while scrolled gives the same answer.
    const top = element.getBoundingClientRect().top + window.scrollY;
    const next = fit(window.innerHeight - top - reserve, rowHeight, min, max);
    const previous = sizeRef.current;
    if (next === previous) return;
    sizeRef.current = next;
    setPageSize(next);
    // Keep the first row that was on screen on the new page.
    setPage((current) => Math.floor(((current - 1) * previous) / next) + 1);
  }, [element, reserve, rowHeight, min, max]);

  useLayoutEffect(() => {
    measure();
  }, [measure]);

  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;
    const onResize = () => {
      clearTimeout(timer);
      timer = setTimeout(measure, 150);
    };
    window.addEventListener('resize', onResize);
    return () => {
      clearTimeout(timer);
      window.removeEventListener('resize', onResize);
    };
  }, [measure]);

  // Back to page 1 whenever what's being listed changes.
  const resetKey = JSON.stringify(resetOn);
  const firstReset = useRef(true);
  useEffect(() => {
    if (firstReset.current) {
      firstReset.current = false;
      return;
    }
    setPage(1);
  }, [resetKey]);

  return { listRef, page, setPage, pageSize };
}

/** The rows of one page, for lists that are already fully loaded. */
export function pageOf<T>(items: T[], page: number, pageSize: number): T[] {
  return items.slice((page - 1) * pageSize, page * pageSize);
}

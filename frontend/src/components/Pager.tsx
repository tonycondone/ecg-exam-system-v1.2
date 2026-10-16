import { useEffect } from 'react';

/**
 * "Showing 11–20 of 57" with Previous / Page 2 of 6 / Next. Hidden when
 * everything fits on one page. If the list shrinks (rows deleted, the page
 * got bigger) and the current page no longer exists, it moves to the last one.
 */
export function Pager({
  page,
  pageSize,
  total,
  onPage,
  noun = 'items',
}: {
  page: number;
  pageSize: number;
  total: number;
  onPage: (page: number) => void;
  /** Plural name of what's listed, e.g. "questions". */
  noun?: string;
}) {
  const lastPage = Math.max(1, Math.ceil(total / pageSize));

  useEffect(() => {
    if (page > lastPage) onPage(lastPage);
  }, [page, lastPage, onPage]);

  if (lastPage <= 1) return null;

  const from = (page - 1) * pageSize + 1;
  const to = Math.min(page * pageSize, total);

  return (
    <nav className="pager" aria-label={`Pages of ${noun}`}>
      <span>
        Showing {from}–{to} of {total} {noun}
      </span>
      <div>
        <button type="button" className="btn ghost small" disabled={page <= 1} onClick={() => onPage(page - 1)}>
          Previous
        </button>
        <span aria-current="page">
          Page {page} of {lastPage}
        </span>
        <button type="button" className="btn ghost small" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>
          Next
        </button>
      </div>
    </nav>
  );
}

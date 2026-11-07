import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { fetchActivity, fetchSignIns } from '@/api/admin';
import type { ConsolePerson } from '@/api/admin';
import { Pager } from '@/components/Pager';
import { usePagination } from '@/hooks/usePagination';
import { formatDate } from '@/utils/dates';
import { initials, roleLabel } from '@/utils/people';
import type { ApiError } from '@/types';

function Person({ person, fallback }: { person: ConsolePerson | null; fallback: string }) {
  if (!person) return <span className="muted">{fallback}</span>;
  return (
    <div className="person">
      <span className="avatar tint">{initials(person.name)}</span>
      <span>
        <b>{person.name}</b>
        <small>{[roleLabel(person.role), person.directorate].filter(Boolean).join(', ')}</small>
      </span>
    </div>
  );
}

export function ActivityLogPage() {
  const [search, setSearch] = useState('');
  // Rows show a person with an avatar, so they're taller than plain rows.
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 70,
    reserve: 110,
    resetOn: [search],
  });
  const { data, error, isLoading } = useQuery({
    queryKey: ['admin', 'activity', page, pageSize, search],
    queryFn: () => fetchActivity(page, pageSize, search),
    placeholderData: keepPreviousData,
  });

  return (
    <div>
      <div className="toolbar">
        <input
          className="input"
          style={{ width: 280 }}
          aria-label="Search by person"
          placeholder="Search by person"
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              setSearch(event.currentTarget.value.trim());
            }
          }}
        />
      </div>
      {error ? (
        <p className="notice">{(error as ApiError).message}</p>
      ) : isLoading || !data ? (
        <p className="muted">Loading the activity log...</p>
      ) : data.data.length === 0 ? (
        <p className="empty">
          {search ? 'Nothing matches that search.' : 'Nothing has been recorded yet.'}
        </p>
      ) : (
        <div ref={listRef}>
          {/* Scrolls sideways on a phone rather than squeezing the columns. */}
          <div className="overflow-x-auto">
          <table className="table">
            <thead>
              <tr>
                <th>Who it concerns</th>
                <th>What happened</th>
                <th>Done by</th>
                <th>When</th>
              </tr>
            </thead>
            <tbody>
              {data.data.map((entry) => (
                <tr key={entry.id}>
                  <td>
                    <Person person={entry.subject} fallback="The organisation" />
                  </td>
                  <td>{entry.description}</td>
                  <td className={entry.actor ? '' : 'muted'}>
                    {entry.actor?.name ?? 'The system'}
                  </td>
                  <td className="whitespace-nowrap">{formatDate(entry.created_at, true)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
          <Pager
            page={page}
            pageSize={pageSize}
            total={data.meta.total}
            onPage={setPage}
            noun="entries"
          />
        </div>
      )}
    </div>
  );
}

export function SignInHistoryPage() {
  const [failedOnly, setFailedOnly] = useState(false);
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 70,
    reserve: 110,
    resetOn: [failedOnly],
  });
  const { data, error, isLoading } = useQuery({
    queryKey: ['admin', 'sign-ins', page, pageSize, failedOnly],
    queryFn: () => fetchSignIns(page, pageSize, failedOnly),
    placeholderData: keepPreviousData,
  });

  return (
    <div>
      <div className="toolbar">
        <div className="tabs" role="tablist" aria-label="Filter sign-ins">
          {[
            [false, 'All attempts'],
            [true, 'Failed only'],
          ].map(([value, label]) => (
            <button
              key={String(value)}
              type="button"
              role="tab"
              aria-selected={failedOnly === value}
              className={failedOnly === value ? 'active' : ''}
              onClick={() => {
                setFailedOnly(value as boolean);
              }}
            >
              {label as string}
            </button>
          ))}
        </div>
      </div>
      {error ? (
        <p className="notice">{(error as ApiError).message}</p>
      ) : isLoading || !data ? (
        <p className="muted">Loading sign-in history...</p>
      ) : data.data.length === 0 ? (
        <p className="empty">
          {failedOnly ? 'No failed attempts recorded.' : 'Nobody has signed in yet.'}
        </p>
      ) : (
        <div ref={listRef}>
          {/* Scrolls sideways on a phone rather than squeezing the columns. */}
          <div className="overflow-x-auto">
          <table className="table">
            <thead>
              <tr>
                <th>Person</th>
                <th>Result</th>
                <th>From</th>
                <th>When</th>
              </tr>
            </thead>
            <tbody>
              {data.data.map((entry) => (
                <tr key={entry.id}>
                  <td>
                    <Person person={entry.user} fallback={entry.email ?? 'Unknown account'} />
                  </td>
                  <td>
                    <span className={`status ${entry.succeeded ? '' : 'locked'}`}>
                      {entry.result}
                    </span>
                  </td>
                  <td className="muted whitespace-nowrap">{entry.ip_address ?? 'Unknown'}</td>
                  <td className="whitespace-nowrap">{formatDate(entry.created_at, true)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
          <Pager
            page={page}
            pageSize={pageSize}
            total={data.meta.total}
            onPage={setPage}
            noun="entries"
          />
        </div>
      )}
    </div>
  );
}

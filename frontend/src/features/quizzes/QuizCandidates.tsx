import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  addCandidates,
  addNote,
  downloadCandidateTemplate,
  downloadResults,
  listQuizCandidates,
  previewCandidates,
  giveExtraTime,
  removeCandidate,
  reopenAttempt,
  resendCode,
  sendCodes,
  showNewCode,
} from '@/api/quizzes';
import { CodeDialog, MinutesDialog, NoteDialog } from '@/features/quizzes/TestDayDialogs';
import { Icon } from '@/components/Icon';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { RowMenu } from '@/components/RowMenu';
import type { RowMenuItem } from '@/components/RowMenu';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { usePagination } from '@/hooks/usePagination';
import { usePermissions } from '@/hooks/usePermissions';
import { inputClassName } from '@/utils/ui';
import type { ApiError, CandidatePreview, EmailStatus, Quiz, QuizCandidate, ResultFilter } from '@/types';

const EMAIL_STATUS: Record<EmailStatus, { label: string; tone: 'gray' | 'blue' | 'green' | 'red' }> = {
  not_sent: { label: 'Not sent', tone: 'gray' },
  queued: { label: 'Sending', tone: 'blue' },
  sent: { label: 'Sent', tone: 'green' },
  failed: { label: 'Failed', tone: 'red' },
};

const RESULT_FILTERS: [ResultFilter, string][] = [
  ['', 'Everyone'],
  ['submitted', 'Submitted'],
  ['passed', 'Passed'],
  ['failed', 'Not passed'],
  ['in_progress', 'Sitting'],
  ['not_started', 'Not started'],
];

/** 66.67 -> "66.7%", 80 -> "80%" */
const formatPercent = (percent: number) => `${Number.isInteger(percent) ? percent : percent.toFixed(1)}%`;

/** "12 min" / "45 s" */
const shortDuration = (ms: number) => (ms >= 60_000 ? `${Math.round(ms / 60_000)} min` : `${Math.max(0, Math.round(ms / 1000))} s`);

/** Someone sitting the quiz: in progress, and how long they have left. */
function LiveProgress({ live }: { live: NonNullable<QuizCandidate['live']> | null }) {
  const left = live ? new Date(live.deadline_at).getTime() - Date.now() : null;

  return (
    <div className="text-sm">
      <p className="text-gray-900">In progress</p>
      {live && left !== null && (
        <p className="text-xs text-gray-900">
          {left > 0 ? `${shortDuration(left)} left` : 'Time up, submitting'}
          {live.extra_minutes > 0 && ` (incl. ${live.extra_minutes} min extra)`}
        </p>
      )}
    </div>
  );
}

const errorMessage = (error: unknown) => {
  const apiError = error as ApiError;
  return apiError.errors ? Object.values(apiError.errors).flat().join(' ') : apiError.message;
};

/**
 * A quiz's candidates and their results: add them from an Excel list
 * (previewed first), email their codes, follow who has started and submitted,
 * and export the results. The list is fixed once the quiz closes.
 */
export function QuizCandidates({ quiz }: { quiz: Quiz }) {
  const queryClient = useQueryClient();
  const fileInput = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<{ file: string; result: CandidatePreview } | null>(null);
  const [onlyProblems, setOnlyProblems] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const canChange = quiz.status !== 'closed';
  // Moderators set the quiz up; invigilators run it in the lab. Both can
  // resend a code email (the moderator may not be around on the day).
  const permissions = usePermissions();
  const setsUp = permissions.canSetUpQuizzes();
  const invigilates = permissions.canInvigilate();
  const [filter, setFilter] = useState<ResultFilter>('');
  // In the lab, while the quiz is open: everyone, those sitting it first (least
  // time left at the top), then those not started, so someone who can't find
  // their code is still on the list.
  const byTimeLeft = invigilates && quiz.status === 'open';

  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 54, resetOn: [search, filter] });
  const { data: candidates, isLoading } = useQuery({
    queryKey: ['quizzes', quiz.id, 'candidates', page, pageSize, search, filter, byTimeLeft],
    queryFn: () =>
      listQuizCandidates(quiz.id, {
        page,
        per_page: pageSize,
        search: search || undefined,
        result: filter || undefined,
        sort: byTimeLeft ? 'time_left' : undefined,
      }),
    placeholderData: keepPreviousData,
    refetchInterval: (query) =>
      (quiz.codes_sending ?? 0) > 0 || query.state.data?.data.some((row) => row.email_status === 'queued')
        ? 3000
        : quiz.status === 'open' || (quiz.results?.started ?? 0) > (quiz.results?.submitted ?? 0)
          ? 15_000
          : false,
  });

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
  };

  const template = useMutation({ mutationFn: () => downloadCandidateTemplate(quiz.id) });
  const exportResults = useMutation({ mutationFn: () => downloadResults(quiz.id) });
  const read = useMutation({
    mutationFn: (file: File) => previewCandidates(quiz.id, file),
    onSuccess: (result, file) => {
      setPreview({ file: file.name, result });
      setOnlyProblems(result.summary.with_problems > 0 && result.summary.ready === 0);
      setNotice(null);
    },
  });
  const add = useMutation({
    mutationFn: () => {
      const ready = (preview?.result.candidates ?? []).filter((row) => row.errors.length === 0);
      return addCandidates(quiz.id, ready, preview?.file ?? '');
    },
    onSuccess: ({ message }) => {
      setPreview(null);
      setNotice(message);
      refresh();
    },
  });
  const remove = useMutation({
    mutationFn: (invitation: QuizCandidate) => removeCandidate(quiz.id, invitation.id),
    onSuccess: () => {
      setNotice(null);
      refresh();
    },
  });
  // Progress shows in the "Sending…" banner and each row's status.
  const send = useMutation({
    mutationFn: () => sendCodes(quiz.id),
    onSuccess: () => {
      setNotice(null);
      refresh();
    },
  });
  const resend = useMutation({
    mutationFn: (invitation: QuizCandidate) => resendCode(quiz.id, invitation.id),
    onSuccess: () => {
      setNotice(null);
      refresh();
    },
  });

  // Test day: extra time / reopen (minutes dialog) and a code shown on screen.
  const [dialog, setDialog] = useState<{ kind: 'extra' | 'reopen'; row: QuizCandidate } | null>(null);
  const [shownCode, setShownCode] = useState<{ name: string; code: string } | null>(null);
  const timeAction = useMutation({
    mutationFn: ({ kind, row, minutes }: { kind: 'extra' | 'reopen'; row: QuizCandidate; minutes: number }) =>
      kind === 'extra' ? giveExtraTime(quiz.id, row.id, minutes) : reopenAttempt(quiz.id, row.id, minutes),
    onSuccess: (message) => {
      setDialog(null);
      setNotice(message);
      refresh();
    },
  });
  const newCode = useMutation({
    mutationFn: (row: QuizCandidate) => showNewCode(quiz.id, row.id),
    onSuccess: (code, row) => {
      setShownCode({ name: row.candidate.name, code });
      refresh();
    },
  });
  const [noteFor, setNoteFor] = useState<QuizCandidate | null>(null);
  const saveNote = useMutation({
    mutationFn: ({ row, body }: { row: QuizCandidate; body: string }) => addNote(quiz.id, row.id, body),
    onSuccess: (_note, { row }) => {
      setNoteFor(null);
      setNotice(`Note saved for ${row.candidate.name}.`);
      refresh();
    },
  });

  const menuItems = (row: QuizCandidate): RowMenuItem[] => [
    ...testDayItems(row),
    ...(invigilates ? [{ label: 'Add note…', onSelect: () => setNoteFor(row) }] : []),
  ];

  const testDayItems = (row: QuizCandidate): RowMenuItem[] => {
    const name = row.candidate.name;
    if (row.submitted) {
      return invigilates ? [{ label: 'Reopen…', onSelect: () => setDialog({ kind: 'reopen', row }) }] : [];
    }
    if (row.started) {
      if (!invigilates) return [];
      return [
        { label: 'Give extra time…', onSelect: () => setDialog({ kind: 'extra', row }) },
        {
          label: 'Show a new code',
          onSelect: () => {
            if (window.confirm(`Make a new code for ${name}? Their current code stops working.`)) newCode.mutate(row);
          },
        },
      ];
    }
    if (!canChange) return [];
    return [
      ...(invigilates
        ? [
            {
              label: 'Show a new code',
              onSelect: () => {
                if (window.confirm(`Make a new code for ${name} to read out? Their current code stops working.`)) newCode.mutate(row);
              },
            },
          ]
        : []),
      ...(permissions.canResendCodes() && row.email_status !== 'not_sent'
        ? [
            {
              label: 'Resend code email',
              disabled: row.email_status === 'queued',
              onSelect: () => {
                if (window.confirm(`Email ${name} a new code? The code they have now stops working once the new one is sent.`)) {
                  resend.mutate(row);
                }
              },
            },
          ]
        : []),
      ...(setsUp
        ? [
            {
              label: 'Remove',
              danger: true,
              onSelect: () => {
                if (window.confirm(`Remove ${name} from this quiz?`)) remove.mutate(row);
              },
            },
          ]
        : []),
    ];
  };

  const onFile = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = ''; // choosing the same file again still triggers a read
    if (file) read.mutate(file);
  };

  const noteTime = (iso: string) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

  // Moderators follow the code emails; in the lab the invigilator sees who is
  // blocked in the Status column and writes notes instead.
  const emailColumn: TableColumn<QuizCandidate> = {
    key: 'email_status',
    header: 'Code email',
    render: (row) => (
      <div>
        <Badge tone={EMAIL_STATUS[row.email_status].tone}>{EMAIL_STATUS[row.email_status].label}</Badge>
        {row.blocked && <p className="mt-1 text-xs text-red-700">Blocked after 5 wrong codes. Show a new code to unblock.</p>}
        {row.email_status === 'failed' && row.email_error && (
          <p className="mt-1 line-clamp-2 max-w-64 text-xs break-words text-red-700" title={row.email_error}>
            {row.email_error}
          </p>
        )}
      </div>
    ),
  };
  const noteColumn: TableColumn<QuizCandidate> = {
    key: 'note',
    header: 'Note',
    render: (row) =>
      row.notes && row.notes.length > 0 ? (
        <div className="max-w-64 space-y-1">
          {row.notes.map((note) => (
            <p key={note.id} className="flex gap-1.5 text-xs text-gray-700" title={`${note.author ?? ''}, ${noteTime(note.created_at)}`}>
              <span className="mt-0.5 shrink-0 text-gray-400">
                <Icon name="edit" size={12} />
              </span>
              <span>{note.body}</span>
            </p>
          ))}
        </div>
      ) : (
        <span className="text-sm text-gray-400">—</span>
      ),
  };

  const columns: TableColumn<QuizCandidate>[] = [
    // One column for who they are: name, then email and staff ID underneath.
    // Phone is in the results export; the table keeps to what's needed on the day.
    {
      key: 'candidate',
      header: 'Candidate',
      render: (row) => (
        <div className="min-w-0">
          <p className="font-medium whitespace-nowrap text-gray-900">{row.candidate.name}</p>
          <p className="text-xs whitespace-nowrap text-gray-500">{row.candidate.email}</p>
          {row.candidate.staff_id && <p className="text-xs text-gray-500">Staff ID {row.candidate.staff_id}</p>}
        </div>
      ),
    },
    ...(invigilates ? [] : [emailColumn]),
    {
      key: 'status',
      header: 'Status',
      render: (row) =>
        row.result ? (
          <div className="whitespace-nowrap">
            <span className="mr-2 text-gray-900">
              {row.result.score}/{row.result.max_score} · {formatPercent(row.result.percent)}
            </span>
            <Badge tone={row.result.passed ? 'green' : 'red'}>{row.result.passed ? 'Passed' : 'Not passed'}</Badge>
            {row.result.submitted_via === 'time_up' && <p className="mt-0.5 text-xs text-gray-500">Time ran out</p>}
            {row.result.reopened && <p className="mt-0.5 text-xs text-gray-500">Reopened once</p>}
          </div>
        ) : row.started ? (
          <LiveProgress live={row.live ?? null} />
        ) : (
          <div className="text-sm">
            <span className="whitespace-nowrap text-gray-400">Not started</span>
            {invigilates && row.blocked && (
              <p className="mt-0.5 text-xs text-red-700">Blocked after 5 wrong codes. Show a new code to unblock.</p>
            )}
          </div>
        ),
    },
    ...(invigilates ? [noteColumn] : []),
    {
      key: 'actions',
      header: '',
      className: 'text-right whitespace-nowrap',
      render: (row) => {
        const items = menuItems(row);
        return items.length > 0 ? <RowMenu label={`Actions for ${row.candidate.name}`} items={items} /> : null;
      },
    },
  ];

  const total = quiz.candidates_count ?? 0;
  const toSend = quiz.codes_to_send ?? 0;
  const sending = quiz.codes_sending ?? 0;
  const results = quiz.results;

  return (
    <section className="rounded-lg border border-gray-200 bg-white p-5">
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h2 className="flex-1 text-lg font-semibold text-gray-900">
          Candidates {total > 0 && <span className="font-normal text-gray-500">({total})</span>}
        </h2>
        {total > 0 && (
          <Button variant="secondary" isLoading={exportResults.isPending} onClick={() => exportResults.mutate()}>
            Export results
          </Button>
        )}
        {setsUp && canChange && (
          <>
            <Button variant="secondary" isLoading={template.isPending} onClick={() => template.mutate()}>
              Download template
            </Button>
            <Button
              variant={toSend > 0 ? 'secondary' : 'primary'}
              isLoading={read.isPending}
              onClick={() => fileInput.current?.click()}
            >
              Upload Excel
            </Button>
            {toSend > 0 && (
              <Button
                isLoading={send.isPending}
                onClick={() => {
                  const who = toSend === 1 ? '1 candidate' : `${toSend} candidates`;
                  if (window.confirm(`Email an access code to ${who}?`)) send.mutate();
                }}
              >
                Send codes ({toSend})
              </Button>
            )}
            <input
              ref={fileInput}
              type="file"
              accept=".xlsx,.csv"
              className="hidden"
              aria-label="Excel file with candidates"
              onChange={onFile}
            />
          </>
        )}
      </div>

      {!canChange && <p className="mb-4 text-sm text-gray-600">This quiz has closed, so the list can no longer change.</p>}
      {sending > 0 && (
        <p className="mb-4 rounded-md bg-blue-50 px-3 py-2 text-sm text-blue-800" role="status">
          Sending {sending === 1 ? '1 code' : `${sending} codes`}… The list updates by itself.
        </p>
      )}
      {results && results.started > 0 && (
        <dl className="mb-4 grid grid-cols-2 gap-3 rounded-md bg-gray-50 p-3 text-sm sm:grid-cols-5" aria-label="Results so far">
          <div>
            <dt className="text-xs text-gray-500">Sitting</dt>
            <dd className="text-lg font-semibold text-gray-900">{Math.max(0, results.started - results.submitted)}</dd>
          </div>
          <div>
            <dt className="text-xs text-gray-500">Submitted</dt>
            <dd className="text-lg font-semibold text-gray-900">{results.submitted}</dd>
          </div>
          <div>
            <dt className="text-xs text-gray-500">Not started</dt>
            <dd className="text-lg font-semibold text-gray-900">
              {Math.max(0, total - results.started)} <span className="text-sm font-normal text-gray-500">of {total}</span>
            </dd>
          </div>
          <div>
            <dt className="text-xs text-gray-500">Passed</dt>
            <dd className="text-lg font-semibold text-green-700">
              {results.passed}
              {results.submitted > 0 && (
                <span className="text-sm font-normal text-gray-500"> of {results.submitted}</span>
              )}
            </dd>
          </div>
          <div>
            <dt className="text-xs text-gray-500">Average score</dt>
            <dd className="text-lg font-semibold text-gray-900">
              {results.average_percent === null ? '—' : formatPercent(results.average_percent)}
            </dd>
          </div>
        </dl>
      )}
      {dialog && (
        <MinutesDialog
          title={dialog.kind === 'extra' ? `Extra time for ${dialog.row.candidate.name}` : `Reopen for ${dialog.row.candidate.name}`}
          description={
            dialog.kind === 'extra'
              ? 'The minutes are added to their deadline. Their page picks it up within half a minute.'
              : 'Their mark is cleared and they carry on with the answers they saved, for the minutes you choose. They sign in again with their code to continue.'
          }
          confirmLabel={dialog.kind === 'extra' ? 'Add time' : 'Reopen'}
          initialMinutes={dialog.kind === 'extra' ? 10 : 15}
          isPending={timeAction.isPending}
          error={timeAction.isError ? errorMessage(timeAction.error) : null}
          onConfirm={(minutes) => timeAction.mutate({ ...dialog, minutes })}
          onClose={() => {
            setDialog(null);
            timeAction.reset();
          }}
        />
      )}
      {shownCode && <CodeDialog name={shownCode.name} code={shownCode.code} onClose={() => setShownCode(null)} />}
      {noteFor && (
        <NoteDialog
          name={noteFor.candidate.name}
          isPending={saveNote.isPending}
          error={saveNote.isError ? errorMessage(saveNote.error) : null}
          onSave={(body) => saveNote.mutate({ row: noteFor, body })}
          onClose={() => {
            setNoteFor(null);
            saveNote.reset();
          }}
        />
      )}
      {[read, template, remove, send, resend, exportResults, newCode].map(
        (mutation, i) =>
          mutation.isError && (
            <p key={i} className="mb-4 text-sm text-red-700" role="alert">
              {errorMessage(mutation.error)}
            </p>
          ),
      )}
      {notice && (
        <p className="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" role="status">
          {notice}
        </p>
      )}

      {preview && (
        <div className="mb-6 rounded-lg border border-brand-100 bg-brand-50/40 p-4">
          <div className="mb-3 flex flex-wrap items-center gap-3">
            <div className="min-w-0 flex-1">
              <p className="font-medium text-gray-900">{preview.file}</p>
              <p className="text-sm text-gray-600">
                {preview.result.summary.total} read: {preview.result.summary.ready} ready
                {preview.result.summary.with_problems > 0 &&
                  `, ${preview.result.summary.with_problems} with problems (these won't be added; fix them in the file and upload again)`}
              </p>
            </div>
            <Button variant="secondary" onClick={() => setPreview(null)}>
              Cancel
            </Button>
            <Button
              isLoading={add.isPending}
              disabled={preview.result.summary.ready === 0}
              onClick={() => add.mutate()}
            >
              {preview.result.summary.ready === 1 ? 'Add 1 candidate' : `Add ${preview.result.summary.ready} candidates`}
            </Button>
          </div>
          {add.isError && (
            <p className="mb-3 text-sm text-red-700" role="alert">
              {errorMessage(add.error)}
            </p>
          )}
          {preview.result.summary.with_problems > 0 && (
            <label className="mb-2 flex items-center gap-2 text-sm text-gray-700">
              <input type="checkbox" checked={onlyProblems} onChange={(event) => setOnlyProblems(event.target.checked)} />
              Show only rows with problems
            </label>
          )}
          <div className="max-h-96 overflow-auto rounded-md border border-gray-200 bg-white">
            <table className="min-w-full text-sm">
              <thead className="sticky top-0 bg-gray-50 text-left text-xs text-gray-500">
                <tr>
                  <th className="px-3 py-2 font-medium">Row</th>
                  <th className="px-3 py-2 font-medium">Name</th>
                  <th className="px-3 py-2 font-medium">Email</th>
                  <th className="px-3 py-2 font-medium">Phone</th>
                  <th className="px-3 py-2 font-medium">Staff ID</th>
                  <th className="px-3 py-2 font-medium">Check</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {preview.result.candidates
                  .filter((row) => !onlyProblems || row.errors.length > 0)
                  .map((row) => (
                    <tr key={row.row} className={row.errors.length > 0 ? 'bg-red-50/60' : undefined}>
                      <td className="px-3 py-2 text-gray-500">{row.row}</td>
                      <td className="px-3 py-2 text-gray-900">{row.name || '—'}</td>
                      <td className="px-3 py-2 text-gray-900">{row.email || '—'}</td>
                      <td className="px-3 py-2 text-gray-700">{row.phone ?? '—'}</td>
                      <td className="px-3 py-2 text-gray-700">{row.staff_id ?? '—'}</td>
                      <td className="px-3 py-2">
                        {row.errors.length > 0 ? (
                          <span className="text-red-700">{row.errors.join(' ')}</span>
                        ) : (
                          <span className="text-green-700">Ready</span>
                        )}
                      </td>
                    </tr>
                  ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {(total > 0 || search !== '' || filter !== '') && (
        <div className="mb-3 flex flex-wrap gap-2">
          <input
            type="search"
            className={`w-full sm:w-72 ${inputClassName}`}
            placeholder="Search name, email or staff ID"
            aria-label="Search candidates"
            defaultValue={search}
            onKeyDown={(event) => {
              if (event.key === 'Enter') setSearch(event.currentTarget.value.trim());
            }}
            onChange={(event) => {
              if (event.target.value === '') setSearch('');
            }}
          />
          <select
            className={inputClassName}
            aria-label="Show"
            value={filter}
            onChange={(event) => setFilter(event.target.value as ResultFilter)}
          >
            {RESULT_FILTERS.map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
          {byTimeLeft && (filter === '' || filter === 'in_progress') && (
            <span className="ml-auto self-center text-xs text-gray-500">Sitting first, least time left first</span>
          )}
        </div>
      )}
      <div ref={listRef}>
        <Table
          columns={columns}
          data={candidates?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage={
            search !== '' || filter !== ''
              ? 'No candidates match. Clear the search or choose "Everyone" to see all.'
              : canChange && setsUp
                ? 'No candidates yet. Download the template, fill in one candidate per row, then upload it.'
                : canChange
                  ? 'No candidates yet. The exam moderator adds them.'
                  : 'No candidates were added to this quiz.'
          }
        />
        <Pager
          page={page}
          pageSize={pageSize}
          total={candidates?.meta.total ?? 0}
          onPage={setPage}
          noun="candidates"
        />
      </div>
    </section>
  );
}

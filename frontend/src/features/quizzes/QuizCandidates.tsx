import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  addCandidates,
  downloadCandidateTemplate,
  listQuizCandidates,
  previewCandidates,
  removeCandidate,
  resendCode,
  sendCodes,
} from '@/api/quizzes';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { usePagination } from '@/hooks/usePagination';
import { inputClassName } from '@/utils/ui';
import type { ApiError, CandidatePreview, EmailStatus, Quiz, QuizCandidate } from '@/types';

const EMAIL_STATUS: Record<EmailStatus, { label: string; tone: 'gray' | 'blue' | 'green' | 'red' }> = {
  not_sent: { label: 'Not sent', tone: 'gray' },
  queued: { label: 'Sending', tone: 'blue' },
  sent: { label: 'Sent', tone: 'green' },
  failed: { label: 'Failed', tone: 'red' },
};

const errorMessage = (error: unknown) => {
  const apiError = error as ApiError;
  return apiError.errors ? Object.values(apiError.errors).flat().join(' ') : apiError.message;
};

/**
 * A quiz's candidates: add them from an Excel list (previewed first), search
 * the list, and remove someone who hasn't started. Fixed once the quiz closes.
 */
export function QuizCandidates({ quiz }: { quiz: Quiz }) {
  const queryClient = useQueryClient();
  const fileInput = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<{ file: string; result: CandidatePreview } | null>(null);
  const [onlyProblems, setOnlyProblems] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const canChange = quiz.status !== 'closed';

  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 54, resetOn: [search] });
  const { data: candidates, isLoading } = useQuery({
    queryKey: ['quizzes', quiz.id, 'candidates', page, pageSize, search],
    queryFn: () => listQuizCandidates(quiz.id, { page, per_page: pageSize, search: search || undefined }),
    placeholderData: keepPreviousData,
    refetchInterval: (query) =>
      (quiz.codes_sending ?? 0) > 0 || query.state.data?.data.some((row) => row.email_status === 'queued') ? 3000 : false,
  });

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
  };

  const template = useMutation({ mutationFn: () => downloadCandidateTemplate(quiz.id) });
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

  const onFile = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = ''; // choosing the same file again still triggers a read
    if (file) read.mutate(file);
  };

  const columns: TableColumn<QuizCandidate>[] = [
    { key: 'name', header: 'Name', render: (row) => row.candidate.name },
    { key: 'email', header: 'Email', render: (row) => row.candidate.email },
    { key: 'phone', header: 'Phone', render: (row) => row.candidate.phone ?? '—' },
    { key: 'staff_id', header: 'Staff ID', render: (row) => row.candidate.staff_id ?? '—' },
    {
      key: 'email_status',
      header: 'Code email',
      render: (row) => (
        <div>
          <Badge tone={EMAIL_STATUS[row.email_status].tone}>{EMAIL_STATUS[row.email_status].label}</Badge>
          {row.email_status === 'failed' && row.email_error && (
            <p className="mt-1 max-w-64 text-xs text-red-700">{row.email_error}</p>
          )}
        </div>
      ),
    },
    {
      key: 'actions',
      header: '',
      className: 'text-right whitespace-nowrap',
      render: (row) =>
        row.started ? (
          <span className="text-xs text-gray-500">Started</span>
        ) : canChange ? (
          <>
            {row.email_status !== 'not_sent' && (
              <Button
                variant="ghost"
                className="px-2 py-1"
                aria-label={`Resend code to ${row.candidate.name}`}
                disabled={resend.isPending || row.email_status === 'queued'}
                onClick={() => {
                  if (window.confirm(`Email ${row.candidate.name} a new code? The code they have now stops working once the new one is sent.`)) {
                    resend.mutate(row);
                  }
                }}
              >
                Resend
              </Button>
            )}
            <Button
              variant="ghost"
              className="px-2 py-1"
              aria-label={`Remove ${row.candidate.name}`}
              disabled={remove.isPending}
              onClick={() => {
                if (window.confirm(`Remove ${row.candidate.name} from this quiz?`)) remove.mutate(row);
              }}
            >
              Remove
            </Button>
          </>
        ) : null,
    },
  ];

  const total = quiz.candidates_count ?? 0;
  const toSend = quiz.codes_to_send ?? 0;
  const sending = quiz.codes_sending ?? 0;

  return (
    <section className="rounded-lg border border-gray-200 bg-white p-5">
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h2 className="flex-1 text-lg font-semibold text-gray-900">
          Candidates {total > 0 && <span className="font-normal text-gray-500">({total})</span>}
        </h2>
        {canChange && (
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
      {[read, template, remove, send, resend].map(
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
                          <span className="text-green-700">{row.known ? 'Ready (known from an earlier quiz)' : 'Ready'}</span>
                        )}
                      </td>
                    </tr>
                  ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {(total > 0 || search !== '') && (
        <input
          type="search"
          className={`mb-3 w-full sm:w-72 ${inputClassName}`}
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
      )}
      <div ref={listRef}>
        <Table
          columns={columns}
          data={candidates?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage={
            search !== ''
              ? 'No candidates match. Clear the search to see everyone.'
              : canChange
                ? 'No candidates yet. Download the template, fill in one candidate per row, then upload it.'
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

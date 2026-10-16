import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useOutletContext } from 'react-router-dom';
import { fetchOrganisation, removeJobRole, renameSubject } from '@/api/admin';
import type { OrganisationDirectorate, OrganisationJobRole } from '@/api/admin';
import { deleteSubject } from '@/api/taxonomy';
import { Icon } from '@/components/Icon';
import { RowMenu } from '@/components/RowMenu';
import { Pager } from '@/components/Pager';
import { pageOf, usePagination } from '@/hooks/usePagination';
import { ListDropdown } from '@/components/ListDropdown';
import type { LayoutContext } from '@/components/AppLayout';
import type { ApiError } from '@/types';
import { plural } from '@/utils/people';

interface Row {
  role: OrganisationJobRole;
  directorate: OrganisationDirectorate;
}

/**
 * Job roles as a list, one level below Directorates: one row per job role
 * with its directorate and its subjects in a dropdown. Adding a subject (or a
 * job role) opens its own page with the parent already chosen.
 */
export function JobRolesPage() {
  const { notify } = useOutletContext<LayoutContext>();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const [search, setSearch] = useState('');
  const [directorateFilter, setDirectorateFilter] = useState('');
  const [openFor, setOpenFor] = useState<number | null>(null);
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 62,
    resetOn: [search, directorateFilter],
  });

  const {
    data: directorates,
    error,
    isLoading,
  } = useQuery({
    queryKey: ['admin', 'organisation'],
    queryFn: fetchOrganisation,
  });

  const run = async (request: Promise<unknown>, done: string) => {
    try {
      await request;
      notify(done);
      void queryClient.invalidateQueries({ queryKey: ['admin'] });
      void queryClient.invalidateQueries({ queryKey: ['taxonomy'] });
    } catch (err) {
      notify((err as ApiError).message);
    }
  };

  if (error) return <p className="notice">{(error as ApiError).message}</p>;
  if (isLoading || !directorates) return <p className="muted">Loading job roles...</p>;

  // Directorates already arrive sorted by name, and their job roles too.
  const rows: Row[] = directorates.flatMap((directorate) =>
    directorate.job_roles.map((role) => ({ role, directorate })),
  );
  const subjectTotal = rows.reduce((sum, { role }) => sum + role.subjects.length, 0);

  const term = search.trim().toLowerCase();
  const shown = rows.filter(
    ({ role, directorate }) =>
      (!directorateFilter || String(directorate.id) === directorateFilter) &&
      (!term ||
        role.name.toLowerCase().includes(term) ||
        role.subjects.some((subject) => subject.name.toLowerCase().includes(term))),
  );

  const deleteRole = ({ role, directorate }: Row) => {
    if (role.questions_count > 0) {
      window.alert(
        `${role.name} has ${plural(role.questions_count, 'question', 'questions')} in the bank, so it can't be deleted.`,
      );
      return;
    }
    if (window.confirm(`Delete ${role.name} from ${directorate.name}?`)) {
      void run(removeJobRole(directorate.id, role.id), `${role.name} was deleted.`);
    }
  };

  const addRoleTo = directorateFilter
    ? `/job-roles/new?directorate=${directorateFilter}`
    : '/job-roles/new';

  return (
    <div>
      <div className="org-tools">
        <label className="org-search">
          <Icon name="search" size={16} />
          <input
            className="input"
            type="search"
            placeholder="Search job roles or subjects"
            aria-label="Search job roles or subjects"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </label>
        <select
          className="org-filter"
          aria-label="Directorate"
          value={directorateFilter}
          onChange={(event) => setDirectorateFilter(event.target.value)}
        >
          <option value="">All directorates</option>
          {directorates.map((d) => (
            <option key={d.id} value={String(d.id)}>
              {d.name}
            </option>
          ))}
        </select>
        <span className="org-sum">
          {plural(rows.length, 'job role', 'job roles')},{' '}
          {plural(subjectTotal, 'subject', 'subjects')}
        </span>
        <Link className="btn small" to={addRoleTo}>
          <Icon name="plus" size={16} /> Add job role
        </Link>
      </div>

      {directorates.length === 0 ? (
        <p className="empty">Add a directorate first. Job roles belong to one.</p>
      ) : rows.length === 0 ? (
        <p className="empty">
          No job roles yet. Add the first one to start filing questions under it.
        </p>
      ) : (
        <div ref={listRef}>
          <section className="box org-list roles" aria-label="Job roles">
            <div className="org-cols" aria-hidden="true">
              <span>Job role</span>
              <span>Directorate</span>
              <span>Subjects</span>
              <span>Questions</span>
              <span />
            </div>
            {shown.length === 0 && (
              <p className="org-none">No job role or subject matches your search.</p>
            )}
            {pageOf(shown, page, pageSize).map((row) => {
              const { role, directorate } = row;
              return (
                <div className="org-row" key={role.id}>
                  <div className="org-name">
                    <b>{role.name}</b>
                    {role.description && <small title={role.description}>{role.description}</small>}
                  </div>
                  <span className="org-dir" title={directorate.name}>
                    {directorate.name}
                  </span>
                  <ListDropdown
                    label={plural(role.subjects.length, 'subject', 'subjects')}
                    emptyLabel="No subjects"
                    panelLabel={`Subjects for ${role.name}`}
                    emptyText={`${role.name} has no subjects yet. Questions need one.`}
                    items={role.subjects.map((subject) => ({
                      id: subject.id,
                      name: subject.name,
                      meta: plural(subject.questions_count, 'question', 'questions'),
                      metaMuted: subject.questions_count === 0,
                    }))}
                    open={openFor === role.id}
                    onToggle={(open) => setOpenFor(open ? role.id : null)}
                    addLabel="Add subject"
                    addTo={`/subjects/new?job_role=${role.id}`}
                    onRename={async (item, name) => {
                      await renameSubject(item.id, name);
                      await run(Promise.resolve(), `${item.name} was renamed to ${name}.`);
                    }}
                    onDelete={(item) => {
                      const subject = role.subjects.find((s) => s.id === item.id);
                      if (!subject) return;
                      if (subject.questions_count > 0) {
                        window.alert(
                          `${subject.name} has ${plural(subject.questions_count, 'question', 'questions')} in the bank, so it can't be deleted.`,
                        );
                        return;
                      }
                      if (window.confirm(`Delete ${subject.name} from ${role.name}?`)) {
                        void run(deleteSubject(subject.id), `${subject.name} was deleted.`);
                      }
                    }}
                  />
                  <span className={role.questions_count === 0 ? 'muted' : ''}>
                    {role.questions_count}
                  </span>
                  <RowMenu
                    label={`${role.name} actions`}
                    items={[
                      {
                        label: 'Add subject',
                        onSelect: () => navigate(`/subjects/new?job_role=${role.id}`),
                      },
                      {
                        label: 'Edit job role',
                        onSelect: () => navigate(`/job-roles/${role.id}/edit`),
                      },
                      { label: 'Delete job role', onSelect: () => deleteRole(row), danger: true },
                    ]}
                  />
                </div>
              );
            })}
          </section>
          <Pager
            page={page}
            pageSize={pageSize}
            total={shown.length}
            onPage={setPage}
            noun="job roles"
          />
        </div>
      )}
    </div>
  );
}

export default JobRolesPage;

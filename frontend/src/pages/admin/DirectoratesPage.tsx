import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useOutletContext } from 'react-router-dom';
import { fetchOrganisation, removeDirectorate, removeJobRole, renameJobRole } from '@/api/admin';
import type { OrganisationDirectorate, OrganisationJobRole } from '@/api/admin';
import { Icon } from '@/components/Icon';
import { RowMenu } from '@/components/RowMenu';
import { Pager } from '@/components/Pager';
import { pageOf, usePagination } from '@/hooks/usePagination';
import { ListDropdown } from '@/components/ListDropdown';
import type { LayoutContext } from '@/components/AppLayout';
import type { ApiError } from '@/types';
import { plural } from '@/utils/people';

/** "3 subjects, 12 questions", or what's missing. */
function roleSummary(role: OrganisationJobRole): string {
  if (role.subjects.length === 0) return 'No subjects yet';
  return `${plural(role.subjects.length, 'subject', 'subjects')}, ${plural(role.questions_count, 'question', 'questions')}`;
}

/**
 * Directorates as a list: one row per directorate with its job roles in a
 * dropdown, so the page stays compact however many roles a directorate has.
 * Adding a job role opens its own page with the directorate already chosen.
 */
export function DirectoratesPage() {
  const { notify } = useOutletContext<LayoutContext>();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const [search, setSearch] = useState('');
  const [openFor, setOpenFor] = useState<number | null>(null);
  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 62, resetOn: [search] });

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
    } catch (err) {
      notify((err as ApiError).message);
    }
  };

  if (error) return <p className="notice">{(error as ApiError).message}</p>;
  if (isLoading || !directorates) return <p className="muted">Loading directorates...</p>;

  const term = search.trim().toLowerCase();
  const shown = term
    ? directorates.filter(
        (d) =>
          d.name.toLowerCase().includes(term) ||
          d.job_roles.some((role) => role.name.toLowerCase().includes(term)),
      )
    : directorates;
  const roleTotal = directorates.reduce((sum, d) => sum + d.job_roles.length, 0);

  const deleteDirectorate = (d: OrganisationDirectorate) => {
    const warning =
      d.users_count > 0
        ? `${plural(d.users_count, 'person is', 'people are')} in ${d.name}. Deleting it leaves them without a directorate. Delete it anyway?`
        : `Delete ${d.name}?`;
    if (window.confirm(warning)) void run(removeDirectorate(d.id), `${d.name} was deleted.`);
  };

  const deleteRole = (d: OrganisationDirectorate, role: OrganisationJobRole) => {
    if (role.questions_count > 0) {
      window.alert(
        `${role.name} has ${plural(role.questions_count, 'question', 'questions')} in the bank, so it can't be deleted.`,
      );
      return;
    }
    if (window.confirm(`Delete ${role.name} from ${d.name}?`)) {
      void run(removeJobRole(d.id, role.id), `${role.name} was deleted.`);
    }
  };

  return (
    <div>
      <div className="org-tools">
        <label className="org-search">
          <Icon name="search" size={16} />
          <input
            className="input"
            type="search"
            placeholder="Search directorates or job roles"
            aria-label="Search directorates or job roles"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </label>
        <span className="org-sum">
          {plural(directorates.length, 'directorate', 'directorates')},{' '}
          {plural(roleTotal, 'job role', 'job roles')}
        </span>
        <Link className="btn small" to="/directorates/new">
          <Icon name="plus" size={16} /> Add directorate
        </Link>
      </div>

      {directorates.length === 0 ? (
        <p className="empty">No directorates yet. Add the first one, then give it job roles.</p>
      ) : (
        <div ref={listRef}>
          <section className="box org-list" aria-label="Directorates">
            <div className="org-cols" aria-hidden="true">
              <span>Directorate</span>
              <span>Job roles</span>
              <span>People</span>
              <span>Exam Moderator</span>
              <span />
            </div>
            {shown.length === 0 && (
              <p className="org-none">No directorate or job role matches “{search.trim()}”.</p>
            )}
            {pageOf(shown, page, pageSize).map((d) => (
              <div className="org-row" key={d.id}>
                <div className="org-name">
                  <b>{d.name}</b>
                  {d.description && <small title={d.description}>{d.description}</small>}
                </div>
                <ListDropdown
                  label={plural(d.job_roles.length, 'job role', 'job roles')}
                  emptyLabel="No job roles"
                  panelLabel={`Job roles in ${d.name}`}
                  emptyText={`${d.name} has no job roles yet.`}
                  items={d.job_roles.map((role) => ({
                    id: role.id,
                    name: role.name,
                    meta: roleSummary(role),
                    metaMuted: role.subjects.length === 0,
                  }))}
                  open={openFor === d.id}
                  onToggle={(open) => setOpenFor(open ? d.id : null)}
                  addLabel="Add job role"
                  addTo={`/job-roles/new?directorate=${d.id}`}
                  onRename={async (item, name) => {
                    await renameJobRole(d.id, item.id, name);
                    await run(Promise.resolve(), `${item.name} was renamed to ${name}.`);
                  }}
                  onDelete={(item) => {
                    const role = d.job_roles.find((r) => r.id === item.id);
                    if (role) deleteRole(d, role);
                  }}
                />
                <span className={d.users_count === 0 ? 'muted' : ''}>{d.users_count}</span>
                <span className={d.moderators.length === 0 ? 'org-sa bad' : 'org-sa'}>
                  {d.moderators.length === 0
                    ? 'No exam moderator yet'
                    : d.moderators.length === 1
                      ? d.moderators[0].name
                      : `${d.moderators[0].name}, ${d.moderators.length - 1} more`}
                </span>
                <RowMenu
                  label={`${d.name} actions`}
                  items={[
                    {
                      label: 'Add job role',
                      onSelect: () => navigate(`/job-roles/new?directorate=${d.id}`),
                    },
                    {
                      label: 'Edit directorate',
                      onSelect: () => navigate(`/directorates/${d.id}/edit`),
                    },
                    {
                      label: 'Delete directorate',
                      onSelect: () => deleteDirectorate(d),
                      danger: true,
                    },
                  ]}
                />
              </div>
            ))}
          </section>
          <Pager
            page={page}
            pageSize={pageSize}
            total={shown.length}
            onPage={setPage}
            noun="directorates"
          />
        </div>
      )}
    </div>
  );
}

export default DirectoratesPage;

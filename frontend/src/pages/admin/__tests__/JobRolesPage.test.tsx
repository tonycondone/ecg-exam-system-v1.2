import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { JobRolesPage } from '@/pages/admin/JobRolesPage';
import { SubjectFormPage } from '@/pages/admin/OrganisationFormPages';
import type { OrganisationDirectorate } from '@/api/admin';

const fetchOrganisation = vi.fn();
const createSubject = vi.fn();
const notify = vi.fn();

vi.mock('@/api/admin', () => ({
  fetchOrganisation: () => fetchOrganisation(),
  removeJobRole: vi.fn(),
  renameSubject: vi.fn(),
  addJobRole: vi.fn(),
  updateJobRole: vi.fn(),
  addDirectorate: vi.fn(),
  updateDirectorate: vi.fn(),
}));
vi.mock('@/api/taxonomy', () => ({
  createSubject: (...args: unknown[]) => createSubject(...args),
  deleteSubject: vi.fn(),
}));

const organisation: OrganisationDirectorate[] = [
  {
    id: 2,
    name: 'Distribution Directorate',
    code: null,
    description: null,
    users_count: 3,
    superadmins_count: 1,
    superadmins: [{ id: 5, name: 'Ama Owusu' }],
    job_roles: [
      {
        id: 7,
        name: 'Assistant RMO',
        description: 'Regional maintenance support',
        questions_count: 12,
        subjects: [
          { id: 1, name: 'General Knowledge', questions_count: 6 },
          { id: 2, name: 'Safety', questions_count: 6 },
        ],
      },
      { id: 8, name: 'Meter technician', description: null, questions_count: 0, subjects: [] },
    ],
  },
  {
    id: 3,
    name: 'Finance Directorate',
    code: null,
    description: null,
    users_count: 1,
    superadmins_count: 0,
    superadmins: [],
    job_roles: [{ id: 9, name: 'Revenue officer', description: null, questions_count: 0, subjects: [] }],
  },
];

function renderAt(path: string) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route element={<Outlet context={{ notify }} />}>
            <Route path="/job-roles" element={<JobRolesPage />} />
            <Route path="/subjects/new" element={<SubjectFormPage />} />
          </Route>
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  fetchOrganisation.mockResolvedValue(organisation);
});

describe('JobRolesPage', () => {
  it('lists every job role with its directorate and question count', async () => {
    renderAt('/job-roles');

    expect(await screen.findByText('Assistant RMO')).toBeInTheDocument();
    expect(screen.getByText('Regional maintenance support')).toBeInTheDocument();
    expect(screen.getByText('Revenue officer')).toBeInTheDocument();
    expect(screen.getByText('3 job roles, 2 subjects')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /No subjects/ })).toHaveLength(2);
  });

  it('opens the subjects dropdown with counts and an Add subject link for that job role', async () => {
    const user = userEvent.setup();
    renderAt('/job-roles');

    await user.click(await screen.findByRole('button', { name: /2 subjects/ }));

    const panel = screen.getByRole('dialog', { name: 'Subjects for Assistant RMO' });
    expect(panel).toHaveTextContent('General Knowledge');
    expect(panel).toHaveTextContent('6 questions');
    expect(screen.getByRole('link', { name: /Add subject/ })).toHaveAttribute('href', '/subjects/new?job_role=7');
  });

  it('filters by directorate and searches subjects too', async () => {
    const user = userEvent.setup();
    renderAt('/job-roles');

    await user.selectOptions(await screen.findByLabelText('Directorate'), '3');
    expect(screen.getByText('Revenue officer')).toBeInTheDocument();
    expect(screen.queryByText('Assistant RMO')).not.toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('Directorate'), '');
    await user.type(screen.getByRole('searchbox'), 'safety');
    expect(screen.getByText('Assistant RMO')).toBeInTheDocument();
    expect(screen.queryByText('Revenue officer')).not.toBeInTheDocument();
  });
});

describe('SubjectFormPage', () => {
  it('preselects the job role and its directorate, then adds the subject there', async () => {
    const user = userEvent.setup();
    createSubject.mockResolvedValue(undefined);
    renderAt('/subjects/new?job_role=7');

    await waitFor(() => expect(screen.getByLabelText(/Directorate/)).toHaveValue('2'));
    expect(screen.getByLabelText(/Job role/)).toHaveValue('7');

    await user.type(screen.getByLabelText(/Subject/), 'Working at height');
    await user.click(screen.getByRole('button', { name: 'Add subject' }));

    await waitFor(() => expect(createSubject).toHaveBeenCalledWith(7, 'Working at height'));
    expect(notify).toHaveBeenCalledWith('Working at height was added to Assistant RMO.');
  });
});

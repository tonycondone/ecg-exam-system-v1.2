import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { DirectoratesPage } from '@/pages/admin/DirectoratesPage';
import { JobRoleFormPage } from '@/pages/admin/OrganisationFormPages';
import type { OrganisationDirectorate } from '@/api/admin';

const fetchOrganisation = vi.fn();
const addJobRole = vi.fn();
const notify = vi.fn();

vi.mock('@/api/admin', () => ({
  fetchOrganisation: () => fetchOrganisation(),
  addJobRole: (...args: unknown[]) => addJobRole(...args),
  removeDirectorate: vi.fn(),
  removeJobRole: vi.fn(),
  renameJobRole: vi.fn(),
  addDirectorate: vi.fn(),
  updateDirectorate: vi.fn(),
}));
vi.mock('@/api/taxonomy', () => ({ createSubject: vi.fn() }));

const organisation: OrganisationDirectorate[] = [
  {
    id: 2,
    name: 'Distribution Directorate',
    code: null,
    description: 'Medium and low-voltage network operations',
    users_count: 14,
    superadmins_count: 1,
    superadmins: [{ id: 5, name: 'Ama Owusu' }],
    job_roles: [
      {
        id: 7,
        name: 'Assistant RMO',
        description: null,
        questions_count: 12,
        subjects: [{ id: 1, name: 'Safety', questions_count: 12 }],
      },
      { id: 8, name: 'Meter technician', description: null, questions_count: 0, subjects: [] },
    ],
  },
  {
    id: 1,
    name: 'Transmission Directorate',
    code: null,
    description: null,
    users_count: 1,
    superadmins_count: 0,
    superadmins: [],
    job_roles: [],
  },
];

function renderAt(path: string) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route element={<Outlet context={{ notify }} />}>
            <Route path="/directorates" element={<DirectoratesPage />} />
            <Route path="/job-roles/new" element={<JobRoleFormPage />} />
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

describe('DirectoratesPage', () => {
  it('lists each directorate on one row and flags a missing superadmin', async () => {
    renderAt('/directorates');

    expect(await screen.findByText('Distribution Directorate')).toBeInTheDocument();
    expect(screen.getByText('Ama Owusu')).toBeInTheDocument();
    expect(screen.getByText('No superadmin yet')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /No job roles/ })).toBeInTheDocument();
  });

  it('opens the job roles dropdown and links Add job role to the directorate', async () => {
    const user = userEvent.setup();
    renderAt('/directorates');

    await user.click(await screen.findByRole('button', { name: /2 job roles/ }));

    const panel = screen.getByRole('dialog', { name: 'Job roles in Distribution Directorate' });
    expect(panel).toHaveTextContent('Assistant RMO');
    expect(panel).toHaveTextContent('1 subject, 12 questions');
    expect(panel).toHaveTextContent('No subjects yet');
    expect(screen.getByRole('link', { name: /Add job role/ })).toHaveAttribute(
      'href',
      '/job-roles/new?directorate=2',
    );
  });

  it('search narrows the list by directorate or job role', async () => {
    const user = userEvent.setup();
    renderAt('/directorates');

    await user.type(await screen.findByRole('searchbox'), 'meter');
    expect(screen.getByText('Distribution Directorate')).toBeInTheDocument();
    expect(screen.queryByText('Transmission Directorate')).not.toBeInTheDocument();
  });
});

describe('JobRoleFormPage', () => {
  it('preselects the directorate it was opened from and adds the job role there', async () => {
    const user = userEvent.setup();
    addJobRole.mockResolvedValue({ id: 9, name: 'Lineman' });
    renderAt('/job-roles/new?directorate=2');

    const select = await screen.findByLabelText(/Directorate/);
    expect(select).toHaveValue('2');

    await user.type(screen.getByLabelText(/Job role/), 'Lineman');
    await user.click(screen.getByRole('button', { name: 'Add job role' }));

    await waitFor(() => expect(addJobRole).toHaveBeenCalledWith(2, 'Lineman', ''));
    expect(notify).toHaveBeenCalledWith('Lineman was added to Distribution Directorate.');
  });
});

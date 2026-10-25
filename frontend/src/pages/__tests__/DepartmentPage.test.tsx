import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import { Pager } from '@/components/Pager';
import { usePagination } from '@/hooks/usePagination';

import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { DepartmentPage } from '@/pages/DepartmentPage';
import type { Department } from '@/types';

/**
 * Regression: GET /departments embeds its paginator under `data` (the same
 * shape as /directorates), while the page consumes flat rows. Before the fix
 * in api/departments.ts, the Table received the paginator object and never
 * rendered a single row. The mock sits at the axios-client layer so the REAL
 * listDepartments unwrap runs end-to-end through the page.
 */
const get = vi.fn();

vi.mock('@/api/client', () => ({
  default: {
    get: (url: string, config?: unknown) => get(url, config),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
  ensureCsrfCookie: vi.fn(),
}));

type DepartmentWithDirectorate = Department & { directorate: { id: number; name: string } };

const department: DepartmentWithDirectorate = {
  id: 1,
  directorate_id: 1,
  name: 'Grid Operations Department',
  code: 'GRID',
  description: 'Overhead and underground network operations',
  status: 'active',
  created_at: '2026-10-16T16:32:37.000000Z',
  updated_at: '2026-10-16T16:32:37.000000Z',
  directorate: { id: 1, name: 'Transmission Directorate' },
};

/** The body the backend actually sends: paginator embedded under `data`. */
const departmentsBody = {
  success: true,
  data: {
    current_page: 2,
    data: [department],
    first_page: 1,
    last_page: 3,
    per_page: 1,
    total: 3,
  },
  meta: { current_page: 2, from: 2, last_page: 3, per_page: 1, to: 2, total: 3 },
  links: { first: '/api/v1/departments', last: '/api/v1/departments', prev: '/api/v1/departments?page=1', next: '/api/v1/departments?page=3' },
  message: '',
};

/** Reference lists also embed their paginator (listDirectorates unwraps it). */
const directoratesBody = {
  success: true,
  data: {
    current_page: 1,
    data: [{ id: 1, name: 'Transmission Directorate', code: 'TRN', description: null, status: 'active' }],
    first_page: 1,
    last_page: 1,
    per_page: 500,
    total: 1,
  },
  meta: { current_page: 1, from: 1, last_page: 1, per_page: 500, to: 1, total: 1 },
  links: null,
  message: '',
};

const setHeight = (height: number) => {
  Object.defineProperty(window, 'innerHeight', { configurable: true, value: height });
};

beforeEach(() => {
  vi.clearAllMocks();
  get.mockImplementation((url: string) => {
    if (url.startsWith('/departments')) return Promise.resolve({ data: departmentsBody });
    if (url.startsWith('/directorates')) return Promise.resolve({ data: directoratesBody });
    return Promise.reject(new Error(`unexpected request: ${url}`));
  });
});

afterEach(() => setHeight(768));

afterEach(() => setHeight(768));

// usePagination is intentionally kept as an explicit import so the test file
// documents that DepartmentPage depends on the pagination hook. It is not
// called directly in this file, so the linter reports it as unused; that is
// expected for a regression test that renders the real page component.
void usePagination;
describe('DepartmentPage', () => {
  it('renders rows from the embedded-paginator /departments response', async () => {
    renderPage();

    // The row only appears if listDepartments flattened the paginator.
    expect(await screen.findByText('Grid Operations Department')).toBeInTheDocument();
    expect(screen.getByText('GRID')).toBeInTheDocument();
    expect(screen.getByText('Transmission Directorate')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'New department' })).toBeInTheDocument();
  });

  it('shows the pager total from the top-level meta', async () => {
    renderPage();
    expect(await screen.findByText('Grid Operations Department')).toBeInTheDocument();

    // usePagination defaults to a browser-height page size (window.innerHeight - 260 - 120),
    // and our test env is tiny. Wait for the resize path to settle on the page we mocked
    // (current_page 2) before asserting on the pager copy.
    await waitFor(
      () => {
        expect(screen.getByText(/Showing \d+–\d+ of 3 departments/)).toBeInTheDocument();
      },
      { timeout: 1500 },
    );
  });
});

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/departments']}>
        <DepartmentPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

import { expect, test, type Locator, type Page, type Route } from '@playwright/test';

type Role = 'superadmin' | 'examiner' | 'moderator' | 'invigilator';

/**
 * Every frontend route is mounted against a stubbed API so this suite proves
 * the route table, guards, layout and page components all boot without
 * needing a database or real data. `auth.smoke.ts` covers the real backend.
 *
 * One stubbed user per role keeps the role-guarded branches reachable; public
 * routes stub `/me` as anonymous (`data: null`) rather than 401 so the browser
 * does not log failed-request console errors.
 */
const NAMES: Record<Role, string> = {
  superadmin: 'Smoke Superadmin',
  examiner: 'Smoke Examiner',
  moderator: 'Smoke Moderator',
  invigilator: 'Smoke Invigilator',
};

const now = () => new Date();
const iso = (minutesFromNow: number) =>
  new Date(now().getTime() + minutesFromNow * 60_000).toISOString();

function userFor(role: Role, mustChangePassword = false) {
  return {
    id: role === 'superadmin' ? 1 : role === 'examiner' ? 2 : role === 'moderator' ? 3 : 4,
    name: NAMES[role],
    email: `${role}@ecg-exam.local`,
    staff_id: null,
    role,
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: mustChangePassword,
    two_factor_enabled: true,
    account_status: 'active',
    directorate_id: role === 'superadmin' ? null : 1,
    directorate: role === 'superadmin' ? null : { id: 1, name: 'Smoke Directorate' },
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

const DIRECTORATE = {
  id: 1,
  name: 'Smoke Directorate',
  code: 'SMK',
  description: null,
  status: 'active',
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const JOB_ROLE = {
  id: 1,
  name: 'Smoke Job Role',
  directorate_id: 1,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const SUBJECT = {
  id: 1,
  name: 'Smoke Subject',
  job_role_id: 1,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const ORGANISATION = [
  {
    ...DIRECTORATE,
    users_count: 1,
    moderators_count: 1,
    moderators: [{ id: 1, name: NAMES.superadmin }],
    job_roles: [
      {
        ...JOB_ROLE,
        description: null,
        questions_count: 0,
        subjects: [{ ...SUBJECT, questions_count: 0 }],
      },
    ],
  },
];

const QUESTION = {
  id: 1,
  directorate_id: 1,
  job_role_id: 1,
  job_role: { id: 1, name: JOB_ROLE.name },
  subject_id: 1,
  subject: { id: 1, name: SUBJECT.name },
  created_by: 2,
  author: userFor('examiner'),
  status: 'draft',
  current_version: {
    id: 1,
    question_id: 1,
    version_number: 1,
    question_text: 'Smoke question?',
    question_type: 'mcq',
    options: [
      { key: 'A', text: 'Yes' },
      { key: 'B', text: 'No' },
    ],
    correct_answer: 'A',
    difficulty: 'easy',
    explanation: null,
    created_by: 2,
    created_at: '2026-01-01T00:00:00Z',
  },
  question_text: 'Smoke question?',
  question_type: 'mcq',
  options: [
    { key: 'A', text: 'Yes' },
    { key: 'B', text: 'No' },
  ],
  correct_answer: 'A',
  difficulty: 'easy',
  explanation: null,
  submitted_at: null,
  approved_at: null,
  rejected_at: null,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const QUIZ = {
  id: 1,
  title: 'ECG Smoke Quiz',
  instructions: null,
  directorate_id: 1,
  job_role_id: 1,
  job_role: JOB_ROLE,
  directorate: { id: 1, name: DIRECTORATE.name },
  question_mode: 'random',
  generated_set_id: null,
  question_set: null,
  draw_counts: { easy: 1, medium: 0, hard: 0 },
  subject_id: null,
  subject: null,
  question_count: 1,
  opens_at: iso(-60),
  closes_at: iso(120),
  duration_minutes: 30,
  pass_mark_percent: 50,
  requires_safe_exam_browser: false,
  status: 'open',
  candidates_count: 0,
  codes_to_send: 0,
  codes_sending: 0,
  results: { started: 0, submitted: 0, passed: 0, average_percent: null },
  started: false,
  blocked_count: 0,
  notes_count: 0,
  creator: { id: 3, name: NAMES.moderator },
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const CLOSED_QUIZ = { ...QUIZ, id: 2, title: 'ECG Smoke Quiz (closed)', status: 'closed' };

const QUESTION_SET = {
  id: 1,
  directorate_id: 1,
  job_role_id: 1,
  job_role: JOB_ROLE,
  generated_by: 1,
  generator: { id: 1, name: NAMES.superadmin },
  question_count: 0,
  generated_at: '2026-01-01T00:00:00Z',
  created_at: '2026-01-01T00:00:00Z',
  questions: [],
};

const EXAM_LAB = {
  counts: { open: 1, scheduled: 0, closed_today: 0, closed: 1, all: 2 },
  blocked: [],
  directorates: [{ id: 1, name: DIRECTORATE.name }],
};

const ATTENDANCE = {
  summary: { invited: 0, present: 0, absent: 0 },
  candidates: [],
};

const SESSION_REPORT = {
  quiz: {
    id: 1,
    title: QUIZ.title,
    directorate: DIRECTORATE.name,
    opens_at: QUIZ.opens_at,
    closes_at: QUIZ.closes_at,
    duration_minutes: QUIZ.duration_minutes,
    pass_mark_percent: QUIZ.pass_mark_percent,
    status: QUIZ.status,
  },
  invigilators: [],
  attendance: ATTENDANCE.summary,
  results: {
    submitted: 0,
    passed: 0,
    highest: null,
    average: null,
    lowest: null,
    time_ran_out: 0,
  },
  actions: {
    extra_time_candidates: 0,
    extra_time_minutes: 0,
    extra_time_everyone: 0,
    codes_shown: 0,
    reopened: 0,
    extended_minutes: 0,
  },
  notes: [],
};

const CANDIDATE_SESSION = {
  candidate: { name: 'Smoke Candidate', email: 'candidate@example.com' },
  quiz: {
    title: QUIZ.title,
    job_role: JOB_ROLE.name,
    instructions: null,
    opens_at: QUIZ.opens_at,
    closes_at: QUIZ.closes_at,
    duration_minutes: QUIZ.duration_minutes,
    question_count: 1,
    pass_mark_percent: QUIZ.pass_mark_percent,
    status: QUIZ.status,
  },
  attempt: { state: 'not_started', deadline_at: null },
  result: null,
};

const CANDIDATE_ATTEMPT = {
  quiz: { title: QUIZ.title, duration_minutes: QUIZ.duration_minutes },
  attempt: {
    started_at: iso(-1),
    deadline_at: iso(29),
    submitted_at: null,
    server_now: iso(0),
  },
  result: null,
  questions: [
    {
      position: 1,
      question_text: 'Smoke question?',
      question_type: 'mcq',
      options: [
        { key: 'A', text: 'Yes' },
        { key: 'B', text: 'No' },
      ],
      answer: null,
      change_number: 0,
    },
  ],
};

function ok(data: unknown) {
  return { success: true, message: 'ok', data };
}

function paginated(data: unknown[] = []) {
  return {
    success: true,
    message: 'ok',
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 25,
      total: data.length,
      from: data.length === 0 ? null : 1,
      to: data.length === 0 ? null : data.length,
    },
    links: { first: null, last: null, prev: null, next: null },
  };
}

/** Taxonomy helpers unwrap a paginator nested under `data`. */
function nested(data: unknown[]) {
  return ok({ data });
}

/**
 * Answers every `/api/v1` request. Specific paths are matched before falling
 * back to an empty paginated list, which is all an empty state needs.
 */
async function stubApi(page: Page, role: Role | null, mustChangePassword = false) {
  const user = role ? userFor(role, mustChangePassword) : null;

  const handler = async (route: Route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace(/^\/api\/v1/, '');
    let body: unknown;

    if (path === '/me') body = ok(user);
    else if (path === '/me/passkeys') body = ok([]);
    else if (path === '/admin/dashboard') {
      body = ok({
        days: 7,
        totals: { total: 0, active: 0, pending: 0, locked: 0 },
        sign_ins: { signed_in: 0, total: 0, change_from_yesterday: 0 },
        series: [{ date: '2026-01-01', sign_ins: 0, failed: 0 }],
        setup: { finished: 0, in_progress: 0, not_started: 0 },
        locked_users: [],
        recent_activity: [],
      });
    } else if (path === '/admin/organisation') body = ok(ORGANISATION);
    else if (path === '/admin/activity' || path === '/admin/sign-ins') body = paginated();
    else if (path === '/users') {
      body = { ...paginated(), counts: { superadmin: 1, examiner: 1, moderator: 1, invigilator: 1 } };
    } else if (path === '/departments') body = paginated();
    else if (path === '/directorates') body = nested([DIRECTORATE]);
    else if (/^\/directorates\/\d+\/roles$/.test(path)) body = nested([JOB_ROLE]);
    else if (/^\/directorates\/\d+$/.test(path)) body = ok(DIRECTORATE);
    else if (path === '/subjects') body = nested([SUBJECT]);
    else if (path === '/exam-lab') body = ok(EXAM_LAB);
    else if (path === '/questions/pipeline') {
      body = ok({
        counts: { draft: 0, pending: 0, approved: 0, rejected: 0, archived: 0 },
        total: 0,
        samples: { draft: [], pending: [], rejected: [] },
      });
    } else if (path === '/questions/approval-queue') body = paginated();
    else if (/^\/questions\/\d+$/.test(path)) body = ok(QUESTION);
    else if (path === '/questions') body = paginated();
    else if (path === '/question-sets/available') {
      body = ok({ easy: 10, medium: 10, hard: 10 });
    } else if (path === '/question-sets') body = paginated([QUESTION_SET]);
    else if (/^\/question-sets\/\d+$/.test(path)) body = ok(QUESTION_SET);
    else if (path === '/quizzes') {
      const status = url.searchParams.get('status');
      const rows = status === 'closed' || status === 'closed_today' ? [CLOSED_QUIZ] : [QUIZ];
      body = paginated(rows);
    } else if (/^\/quizzes\/\d+\/candidates$/.test(path)) body = paginated();
    else if (/^\/quizzes\/\d+\/attendance$/.test(path)) body = ok(ATTENDANCE);
    else if (/^\/quizzes\/\d+\/report$/.test(path)) body = ok(SESSION_REPORT);
    else if (/^\/quizzes\/\d+$/.test(path)) {
      body = ok(path.endsWith('/2') ? CLOSED_QUIZ : QUIZ);
    } else if (path === '/candidate/session') body = ok(CANDIDATE_SESSION);
    else if (path === '/candidate/attempt') body = ok(CANDIDATE_ATTEMPT);
    else if (path === '/candidate/attempt/clock') {
      body = ok({
        deadline_at: CANDIDATE_ATTEMPT.attempt.deadline_at,
        submitted_at: null,
        server_now: iso(0),
      });
    } else if (path === '/candidate/attempt/review') {
      body = ok({
        result: {
          submitted_at: iso(0),
          score: 0,
          max_score: 1,
          percent: 0,
          passed: false,
          pass_mark_percent: 50,
        },
        questions: [],
      });
    } else body = paginated();

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });
  };

  // One glob for flat paths and one for anything nested; a single `*` does not
  // cross a `/` in Playwright's glob matcher.
  await page.route('**/api/v1/*', handler);
  await page.route('**/api/v1/**', handler);
}

/** Fails the test on an uncaught page error or a console error. */
function watchForErrors(page: Page) {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(`console: ${message.text()}`);
  });
  return errors;
}

interface RouteCase {
  path: string;
  role: Role | null;
  /** Something the page only shows after it has mounted. */
  marker: (page: Page) => Locator;
  /** Set for redirects. */
  url?: RegExp;
  mustChangePassword?: boolean;
}

const heading = (page: Page, name: string) => page.getByRole('heading', { name }).first();
const text = (page: Page, value: string) => page.getByText(value, { exact: false }).first();

/**
 * One entry per route in `src/routes/AppRoutes.tsx`, plus the redirects and
 * the catch-all. Each entry picks a role allowed to reach it.
 */
const ROUTES: RouteCase[] = [
  // Public / candidate routes.
  { path: '/login', role: null, marker: (page) => heading(page, 'Welcome back!') },
  {
    path: '/login/verify',
    role: null,
    url: /\/login$/,
    marker: (page) => heading(page, 'Welcome back!'),
  },
  { path: '/forgot-password', role: null, marker: (page) => heading(page, 'Forgot your password?') },
  { path: '/unauthorized', role: null, marker: (page) => heading(page, '403 — Unauthorized') },
  { path: '/quiz', role: null, marker: (page) => heading(page, 'Sign in to your quiz') },
  { path: '/quiz/start', role: null, marker: (page) => heading(page, QUIZ.title) },
  { path: '/quiz/take', role: null, marker: (page) => heading(page, QUIZ.title) },
  {
    path: '/change-password',
    role: 'superadmin',
    mustChangePassword: true,
    marker: (page) => heading(page, 'Choose your password'),
  },

  // The projector screen, outside the app layout.
  { path: '/room/1', role: 'invigilator', marker: (page) => text(page, QUIZ.title) },

  // Exam lab.
  {
    path: '/exam-lab',
    role: 'invigilator',
    url: /\/exam-lab\/open$/,
    marker: (page) => text(page, 'Exam lab'),
  },
  { path: '/exam-lab/open', role: 'invigilator', marker: (page) => text(page, 'Exam lab') },
  { path: '/exam-lab/upcoming', role: 'invigilator', marker: (page) => text(page, 'Exam lab') },
  { path: '/exam-lab/completed', role: 'invigilator', marker: (page) => text(page, 'Exam lab') },
  {
    path: '/exam-lab/quiz/1',
    role: 'invigilator',
    marker: (page) => heading(page, QUIZ.title),
  },
  { path: '/exam-lab/attendance', role: 'invigilator', marker: (page) => text(page, 'Attendance sheet') },
  { path: '/exam-lab/reports', role: 'invigilator', marker: (page) => text(page, 'Session reports') },
  {
    path: '/exam-lab/reports/1',
    role: 'invigilator',
    marker: (page) => heading(page, 'Session report'),
  },
  { path: '/exam-lab/display', role: 'invigilator', marker: (page) => text(page, 'Room display') },
  {
    path: '/quizzes/completed',
    role: 'invigilator',
    marker: (page) => heading(page, 'Completed quizzes'),
  },

  // Dashboards: superadmin (IT console) and the directorate pipeline.
  {
    path: '/',
    role: 'superadmin',
    url: /\/dashboard$/,
    marker: (page) => text(page, 'Sign-in activity'),
  },
  { path: '/dashboard', role: 'superadmin', marker: (page) => text(page, 'Sign-in activity') },
  {
    path: '/dashboard',
    role: 'moderator',
    marker: (page) => heading(page, `Welcome back, ${NAMES.moderator}`),
  },
  {
    path: '/dashboard',
    role: 'examiner',
    marker: (page) => heading(page, `Welcome back, ${NAMES.examiner}`),
  },
  {
    path: '/dashboard',
    role: 'invigilator',
    url: /\/quizzes$/,
    marker: (page) => heading(page, 'All quizzes'),
  },

  // Questions.
  { path: '/questions', role: 'examiner', marker: (page) => heading(page, 'My questions') },
  { path: '/questions/new', role: 'examiner', marker: (page) => heading(page, 'New question') },
  { path: '/questions/import', role: 'examiner', marker: (page) => text(page, 'Upload questions') },
  { path: '/questions/1', role: 'examiner', marker: (page) => heading(page, 'Edit question') },
  { path: '/approvals', role: 'moderator', marker: (page) => text(page, 'Approval queue') },
  {
    path: '/question-pipeline',
    role: 'superadmin',
    url: /\/dashboard$/,
    marker: (page) => text(page, 'Sign-in activity'),
  },
  { path: '/question-bank', role: 'moderator', marker: (page) => text(page, 'Question bank') },
  { path: '/question-sets', role: 'moderator', marker: (page) => heading(page, 'Question sets') },
  {
    path: '/question-sets/1',
    role: 'moderator',
    marker: (page) => heading(page, `${JOB_ROLE.name} set`),
  },

  // Quizzes: moderators keep their own list, invigilators see everything.
  { path: '/quizzes', role: 'moderator', marker: (page) => heading(page, 'Quizzes') },
  { path: '/quizzes', role: 'invigilator', marker: (page) => heading(page, 'All quizzes') },
  { path: '/quizzes/new', role: 'moderator', marker: (page) => heading(page, 'New quiz') },
  { path: '/quizzes/1', role: 'moderator', marker: (page) => heading(page, QUIZ.title) },
  { path: '/quizzes/1/edit', role: 'moderator', marker: (page) => heading(page, 'Edit quiz') },

  // IT admin console.
  {
    path: '/users',
    role: 'superadmin',
    marker: (page) => page.getByRole('tablist', { name: 'Filter by role' }),
  },
  { path: '/departments', role: 'superadmin', marker: (page) => heading(page, 'Departments') },
  { path: '/directorates', role: 'superadmin', marker: (page) => text(page, 'Add directorate') },
  { path: '/directorates/new', role: 'superadmin', marker: (page) => heading(page, 'Add directorate') },
  {
    path: '/directorates/1/edit',
    role: 'superadmin',
    marker: (page) => heading(page, `Edit ${DIRECTORATE.name}`),
  },
  { path: '/job-roles/new', role: 'superadmin', marker: (page) => heading(page, 'Add job role') },
  {
    path: '/job-roles/1/edit',
    role: 'superadmin',
    marker: (page) => heading(page, `Edit ${JOB_ROLE.name}`),
  },
  { path: '/subjects/new', role: 'superadmin', marker: (page) => heading(page, 'Add subject') },
  { path: '/job-roles', role: 'superadmin', marker: (page) => text(page, 'Add job role') },
  {
    path: '/activity',
    role: 'superadmin',
    marker: (page) => page.getByRole('textbox', { name: 'Search by person' }),
  },
  {
    path: '/sign-ins',
    role: 'superadmin',
    marker: (page) => page.getByRole('tablist', { name: 'Filter sign-ins' }),
  },
  { path: '/account', role: 'superadmin', marker: (page) => text(page, 'Personal information') },

  // Catch-all.
  {
    path: '/this/route/does/not/exist',
    role: null,
    marker: (page) => heading(page, '404 — Page not found'),
  },
];

for (const routeCase of ROUTES) {
  const who = routeCase.role ?? 'anonymous visitor';
  test(`${who} can load ${routeCase.path}`, async ({ page }) => {
    const errors = watchForErrors(page);
    await stubApi(page, routeCase.role, routeCase.mustChangePassword);

    await page.goto(routeCase.path);

    if (routeCase.url) {
      await expect(page).toHaveURL(routeCase.url);
    }
    await expect(routeCase.marker(page)).toBeVisible();
    expect(errors).toEqual([]);
  });
}

test('an anonymous visitor is sent to /login from a protected route', async ({ page }) => {
  await stubApi(page, null);
  await page.goto('/users');

  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByRole('heading', { name: 'Welcome back!' })).toBeVisible();
});

test('a role without access is sent to /unauthorized', async ({ page }) => {
  await stubApi(page, 'examiner');
  await page.goto('/users');

  await expect(page).toHaveURL(/\/unauthorized$/);
  await expect(page.getByRole('heading', { name: '403 — Unauthorized' })).toBeVisible();
});

# ECG Training Centre Question Bank & Examination System — Frontend

A React + TypeScript single-page application that talks to the Laravel API
backend using Laravel Sanctum SPA (cookie-based) authentication.

> **Note on how this project was created:** every file in this project —
> `package.json`, Vite/TypeScript/Tailwind/ESLint config, and all source
> files — was hand-written to match what a real
> `npm create vite@latest -- --template react-ts` scaffold plus the listed
> dependencies would produce. **No `npm`/`node`/`vite` commands were run**
> to generate or verify this project, because Node.js/npm are not available
> in the environment that built it. See "Getting started" below for what
> you need to do once Node is available.

## Tech stack

- **React 18** + **TypeScript 5**
- **Vite 5** (`@vitejs/plugin-react`) for dev server/build
- **React Router 6** for client-side routing and route guards
- **TanStack React Query 5** for server state (queries/mutations, caching)
- **Axios 1.7** for HTTP, configured for Sanctum cookie auth + CSRF
- **React Hook Form 7** + **Zod 3** (`@hookform/resolvers`) for forms/validation
- **Tailwind CSS 3** for styling
- **Vitest 2** + **Testing Library** for unit tests
- **ESLint** (`typescript-eslint`) + **Prettier** for linting/formatting

## Folder structure

```
src/
  api/          Axios instance (client.ts) + per-resource API modules
                (auth.ts, questions.ts, exams.ts, users.ts) + queryClient.ts
  components/   Reusable UI: Button, Table, Modal, FormField, Spinner,
                Badge, AppLayout, ProtectedRoute
  pages/        One component per route (see "Pages" below)
  features/     Domain-specific hooks grouped by feature:
                questions/, approvals/, exams/, users/
  hooks/        useAuth, usePermissions
  routes/       AppRoutes.tsx - the central route table with role guards
  context/      AuthContext.tsx
  types/        TypeScript interfaces matching backend entities
  utils/        formatDate, formatDateTime, formatCountdown, debounce
  App.tsx       Provider composition (QueryClientProvider > BrowserRouter >
                AuthProvider > AppRoutes)
  main.tsx      React 18 root bootstrap with StrictMode
```

## Authentication model

This app uses **Laravel Sanctum SPA (cookie) authentication**, not token
auth:

- `src/api/client.ts` configures Axios with `withCredentials: true` and
  `withXSRFToken: true` so the `XSRF-TOKEN` cookie Sanctum sets is
  automatically echoed back as the `X-XSRF-TOKEN` header on every
  state-changing request.
- `src/api/auth.ts` calls `GET /sanctum/csrf-cookie` (on the app domain,
  not under `/api/v1`) before `POST /auth/login`, as Sanctum requires.
- `AuthContext` fetches `GET /auth/me` on mount to restore the session,
  and exposes `user`, `isAuthenticated`, `login()`, `logout()`.
- A 401 response from any request redirects the browser to `/login`.

## Role-based access control

`UserRole = 'it-admin' | 'admin' | 'superadmin' | 'candidate'`.

`usePermissions()` centralizes role checks (`canApprove`, `canManageUsers`,
`canManageQuestions`, `canManageExams`, `isCandidate`, etc.) so pages never
compare `user.role` strings directly. `ProtectedRoute` (in
`src/components/ProtectedRoute.tsx`) wraps routes with an optional
`allowedRoles` prop, redirecting to `/login` (unauthenticated) or
`/unauthorized` (wrong role). See `src/routes/AppRoutes.tsx` for the full
mapping of routes to roles.

## Pages

| Page | Route | Notes |
| --- | --- | --- |
| LoginPage | `/login` | Zod-validated email/password form |
| DashboardPage | `/dashboard` | Role-aware summary cards |
| QuestionsListPage | `/questions` | Status-filter tabs: draft/pending/approved/rejected |
| QuestionEditorPage | `/questions/new`, `/questions/:id` | Dynamic MCQ options via `useFieldArray` |
| ApprovalQueuePage | `/approvals` | Approve / reject-with-comment modal |
| QuestionBankPage | `/question-bank` | Approved questions only, search + difficulty filter |
| ExamBlueprintBuilderPage | `/exam-blueprints` | Dynamic distribution rows, validate before save |
| ExamGenerationPage | `/exam-generation` | Generate exam from a validated blueprint |
| CandidateExamsPage | `/my-exams` | Candidate's assigned exams |
| ExamTakingPage | `/exams/:examId/take` | Timer, autosave, nav sidebar — see Security notes |
| ExamResultsPage | `/exams/:examId/results` | Score/percentage/pass-fail |
| UsersPage | `/users` | it-admin only |
| DirectoratesPage | `/directorates` | it-admin only |
| UnauthorizedPage | `/unauthorized` | 403 message |
| NotFoundPage | `*` | 404 message |

## Security notes (implemented, not just commented)

- **Candidates never receive the correct answer.** `src/types/exam-taking.ts`
  defines `CandidateExamQuestion`, a type with **no** `correct_answer` or
  `explanation` fields — distinct from the admin-only `Question` /
  `QuestionVersion` types in `src/types/question.ts`. `ExamTakingPage` only
  ever imports and renders `CandidateExamQuestion`, so even if a future
  change to the admin types added more admin-only fields, the exam-taking
  UI has no code path that can reference them.
- CSRF protection is handled via Sanctum's `XSRF-TOKEN` cookie / 
  `X-XSRF-TOKEN` header convention, configured once in `src/api/client.ts`.
- All session state lives in httpOnly cookies managed by the browser/Sanctum
  — no auth tokens are stored in `localStorage`/`sessionStorage`.

## Getting started (once Node.js/npm are available)

This project was **not** built with `npm create vite@latest` and no
`npm`/`node` commands have been run against it. Before it will run, you
need to:

```bash
cd frontend
npm install
cp .env.example .env.local   # adjust VITE_API_BASE_URL if needed
npm run dev
```

Other scripts once dependencies are installed:

```bash
npm run build      # type-check + production build
npm run lint        # ESLint
npm run test        # Vitest (run once)
npm run test:watch  # Vitest (watch mode)
npm run format       # Prettier --write
```

## Tests

Two Vitest + Testing Library suites are included:

- `src/pages/__tests__/LoginPage.test.tsx` — asserts required-field and
  email-format validation errors render, and that `login()` is called with
  the submitted credentials.
- `src/hooks/__tests__/usePermissions.test.tsx` — asserts role-check helpers
  (`canApprove`, `canManageUsers`, `isSuperadmin`, etc.) return correct
  values for each `UserRole`.

These were written against standard Vitest/Testing Library conventions but
have **not been executed**, since Node.js/npm are unavailable in the
environment that authored them. Run `npm run test` once dependencies are
installed to verify.

# ECG Training Centre Question Bank — Frontend

A React + TypeScript single-page application that talks to the Laravel API
backend using Laravel Sanctum SPA (cookie-based) authentication.

> **Verified:** this app is built and checked with real npm tooling — `npm ci`,
> `npm run lint` (0 warnings), `npx tsc -b`, `npm run test` (51 tests / 11
> suites) and `npm run build` all pass, and the login → 2FA → dashboard flow was
> driven end-to-end in a headless browser.

## Tech stack

- **React 18** + **TypeScript 5**
- **Vite 5** (`@vitejs/plugin-react`) for dev server and build
- **React Router 6** for client-side routing and route guards
- **TanStack React Query 5** for server state (queries, mutations, caching)
- **Axios** for HTTP, configured for Sanctum cookie auth + CSRF
- **React Hook Form 7** + **Zod 3** (`@hookform/resolvers`) for forms and
  validation
- **Tailwind CSS 3** for styling
- **SAPUI5 / OpenUI5 Web Components 2.27** for Fiori-styled controls (see
  "UI5 integration" below)
- **Vitest 2** + **Testing Library** for unit tests
- **ESLint** (`typescript-eslint`) + **Prettier** for linting and formatting

Exact pinned versions are in `package.json`, `package-lock.json` and
[../requirements.txt](../requirements.txt).

## Folder structure

```
src/
  api/          Axios instance (client.ts) + per-resource API modules
                (auth.ts, questions.ts, users.ts, departments.ts,
                 taxonomy.ts, admin.ts) + error.ts + queryClient.ts
  components/   Reusable UI: Button, Table, Modal (ui5-dialog), FormField,
                Pager, Spinner, Badge, AppLayout (UI5 shell controls),
                ProtectedRoute
  pages/        One component per route (see "Routes" below)
  pages/admin/  Superadmin (IT) console pages (AdminDashboardPage, DirectoratesPage,
                JobRolesPage, OrganisationFormPages, LogsPages, AccountPage)
  features/     Domain-specific hooks grouped by feature: questions/
  hooks/        useAuth, usePermissions
  routes/       AppRoutes.tsx — the central route table with role guards
  context/      AuthContext.tsx
  types/        TypeScript interfaces matching backend entities
  utils/        formatDate, formatDateTime, formatCountdown, debounce
  App.tsx       Provider composition (QueryClientProvider > BrowserRouter >
                AuthProvider > AppRoutes)
  main.tsx      React 18 root bootstrap: UI5 Assets.js + styles.css,
                ThemeProvider(staticCssInjected), StrictMode
```

## Authentication model

This app uses **Laravel Sanctum SPA (cookie) authentication**, not token auth:

- `src/api/client.ts` configures Axios with `withCredentials: true` and
  `withXSRFToken: true` so the `XSRF-TOKEN` cookie Sanctum sets is automatically
  echoed back as the `X-XSRF-TOKEN` header on every state-changing request.
- `src/api/auth.ts` calls `GET /sanctum/csrf-cookie` (on the app domain, not
  under `/api/v1`) before `POST /login`, as Sanctum requires.
- Sign-in is two-step: `POST /login` with credentials returns either the user
  (never in practice — 2FA is mandatory) or a short-lived `challenge_token`;
  `POST /login/two-factor` (code from the authenticator app) completes sign-in,
  and a first-time user enrols via `POST /login/two-factor/setup` (QR code +
  secret).
- `AuthContext` fetches `GET /me` on mount to restore the session, and exposes
  `user`, `isAuthenticated`, `login()` and `logout()`.
- A 401 response from any request redirects the browser to `/login`.
- Users on a temporary password are forced to `/change-password`
  (`POST /me/password`); everything else answers `403 password_change_required`
  until it is replaced.
- "Forgot password?" is informational only: recovery is admin-driven (a Superadmin (IT)
  issues a temporary password) because no mail service is configured.

## Role-based access control

`UserRole = 'superadmin' | 'moderator' | 'examiner'` (this release has no
candidates).

`usePermissions()` centralises role checks (`canApprove`, `canManageUsers`,
`canManageQuestions`, `canDrawSets`, `isItAdmin`, …) so pages never compare
`user.role` strings directly. `ProtectedRoute` (in
`src/components/ProtectedRoute.tsx`) wraps routes with an optional `allowedRoles`
prop, redirecting to `/login` (unauthenticated) or `/unauthorized` (wrong role).
See `src/routes/AppRoutes.tsx` for the full mapping of routes to roles; the
backend enforces the same rules in `backend/app/Policies/` — the hook must stay a
mirror of those policies.

## Routes

| Route | Page | Roles |
| --- | --- | --- |
| `/login` | LoginPage | public |
| `/login/verify` | TwoFactorPage (6-digit TOTP entry) | public (challenge token) |
| `/forgot-password` | ForgotPasswordPage (informational) | public |
| `/change-password` | ChangePasswordPage | any signed-in user |
| `/dashboard` | Superadmin (IT) → AdminDashboardPage, otherwise DashboardPage | any signed-in user |
| `/questions` | QuestionsListPage (status tabs incl. archived) | examiner, exam moderator |
| `/questions/new`, `/questions/:id` | QuestionEditorPage | examiner, exam moderator |
| `/questions/import` | QuestionImportPage (Word upload: preview → confirm) | examiner, exam moderator |
| `/approvals` | ApprovalQueuePage (approve / reject-with-comment) | exam moderator |
| `/question-bank` | QuestionBankPage (approved questions, search + difficulty) | exam moderator |
| `/question-sets`, `/question-sets/:id` | QuestionSetsPage / QuestionSetPage (draw + export to Word) | exam moderator |
| `/users` | UsersPage | Superadmin (IT) |
| `/departments` | DepartmentPage | Superadmin (IT) |
| `/directorates` (+ `/new`, `/:id/edit`) | DirectoratesPage / DirectorateFormPage | Superadmin (IT) |
| `/job-roles` (+ `/new`, `/:id/edit`) | JobRolesPage / JobRoleFormPage | Superadmin (IT) |
| `/subjects/new` | SubjectFormPage | Superadmin (IT) |
| `/activity`, `/sign-ins` | ActivityLogPage, SignInHistoryPage | Superadmin (IT) |
| `/account` | AccountPage | Superadmin (IT) |
| `/unauthorized` | UnauthorizedPage (403 message) | any |
| `*` | NotFoundPage (404) | any |

`/question-pipeline` redirects to `/dashboard` (the pipeline board now lives on
the dashboard as a single `/questions/pipeline` request).

## Security notes (implemented, not just commented)

- **Correct answers never leave the server for anyone who may not see them.**
  `src/types/question.ts` notes that `Question` / `QuestionVersion` carry
  `correct_answer` and `explanation`, and the API only serves them to the
  question's author and their directorate's exam moderators — the same rule the
  backend `QuestionPolicy` enforces (403 otherwise, audit-logged). Superadmins (IT)
  cannot read question content at all.
- CSRF protection is handled via Sanctum's `XSRF-TOKEN` cookie / `X-XSRF-TOKEN`
  header convention, configured once in `src/api/client.ts`.
- All session state lives in httpOnly cookies managed by the browser/Sanctum — no
  auth tokens are stored in `localStorage` or `sessionStorage`.
- Route guards are UX only; every permission decision is re-checked by the API
  (policies + `role:`/`active`/`session.current`/`password.changed` middleware).

## UI5 integration

`src/main.tsx` imports `@ui5/webcomponents/dist/Assets.js` and
`@ui5/webcomponents-react/styles.css`, and wraps the app in
`<ThemeProvider staticCssInjected>` (required — without it the controls have no
theme). Integration points: `src/components/Modal.tsx` (a `ui5-dialog` with the
same props the old modal had) and `src/components/AppLayout.tsx` (UI5 controls in
the app chrome). In component tests that render these without `main.tsx`, Vitest
may log `[LocaleData] Falling back to loading "en" locale data from CDN` — a
test-harness artifact, not app behaviour.

## Getting started

```bash
cd frontend
npm ci
npm run dev        # http://localhost:3000 (strict port)
```

The dev server proxies `/api` and `/sanctum` to `http://127.0.0.1:8000`
(`vite.config.ts`), so the default relative `VITE_API_BASE_URL=/api/v1` works
with the backend's `php artisan serve` and keeps the browser same-origin for
Sanctum cookies. To point the SPA somewhere else, create `.env.local` with
`VITE_API_BASE_URL=<backend-url>/api/v1` (no trailing slash) — see `.env.example`.

Other scripts:

```bash
npm run build      # type-check + production build
npm run lint       # ESLint, fails on any warning (CI mode)
npm run test       # Vitest (run once)
npm run test:watch # Vitest (watch mode)
npm run format     # Prettier --write
```

## Tests

11 Vitest + Testing Library suites, **51 tests**, all passing:

| Suite | Covers |
| --- | --- |
| `pages/__tests__/LoginPage.test.tsx` | required-field + email-format errors render, `login()` called with submitted credentials |
| `pages/__tests__/TwoFactorPage.test.tsx` | QR code for first-time setup, six-digit entry/paste, verify call, attempts-left + lockout messages |
| `pages/__tests__/ChangePasswordPage.test.tsx` | temporary-password gate, password rules, confirmation mismatch, submit |
| `pages/__tests__/QuestionImportPage.test.tsx` | Word document preview, only ready questions sent for approval, unreadable-document errors |
| `pages/admin/__tests__/DirectoratesPage.test.tsx` | directorate rows + missing-moderator flag, search |
| `pages/admin/__tests__/JobRolesPage.test.tsx` | job-role list, subjects dropdown with counts, filters/preselection |
| `hooks/__tests__/usePermissions.test.tsx` | role-check helpers per `UserRole`, unauthenticated defaults |
| `features/questions/__tests__/QuestionPipeline.test.tsx` | stage counts, stage browsing, approve/reject + archive visibility per role |
| `components/__tests__/Modal.test.tsx` | `ui5-dialog` mounts with title/content/footer; renders nothing closed |
| `components/__tests__/AppLayout.test.tsx` | role-correct menu per role (console vs workspace), dark-mode toggle |
| `components/__tests__/Pager.test.tsx` | page position/size, filter resets, out-of-range page handling |

Run them with `npm run test` (CI runs the same with `--coverage`).

## Production build

`vite.config.ts` turns sourcemaps off, chunks vendors (react, tanstack-query, the
form stack) for long-term caching, and serves the following security headers from
the dev and preview servers:

- `Content-Security-Policy`
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(),
  interest-cohort=()`

Port 3000 is `strictPort: true` on purpose — the backend only accepts sign-in
sessions from `:3000` (via `SANCTUM_STATEFUL_DOMAINS`), so a silently drifted port
looks like "logged out immediately".

## Live state verified from this machine

- Frontend dependencies installed (`frontend/node_modules` present).
- No frontend dev server was running on `http://localhost:3000` at the time of
  writing — start one with `npm run dev` if you need the SPA locally.
- The backend it proxies to was verified live on `http://127.0.0.1:8000`
  (`GET /up` → `200` in roughly 30–60 ms after warm-up).
- React 18.3.1, TypeScript 5.9.3, Vite 5.4.21, Vitest 2.1.9, React Router 6.30.6,
  TanStack Query 5.104.1, React Hook Form 7.89.0, Zod 3.25.76, Axios 1.20.0,
  SAPUI5 web components 2.27.2.

# ECG Frontend

The React 19 + TypeScript SPA for the ECG Question Bank & Examination System.

Two applications, one repository:

```text
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API. Auth, RBAC, and business logic.
frontend/  React 19 + TypeScript SPA. Admin console and author/reviewer workspace.
```

This is the `frontend/` half. The backend is in `backend/`.

## What you are looking at

A question bank and examination system for ECG Training Centre: authors write and
review questions, admins run quizzes for candidates, and candidates sit timed
exams through a browser.

![Staff sign-in card: email, password, and Log in button](../docs/images/screenshot-staff-signin.png)

![Candidate quiz sign-in: email, access code, and Sign in button](../docs/images/screenshot-quiz-signin.png)

Five roles each do one piece of a recruitment test:

![The five roles in plain words: Superadmin (IT), Examiner, Exam Moderator, Invigilator, Candidate](../docs/images/readme-roles.png)

| Role | Does | Sees |
|---|---|---|
| Superadmin (IT) | Creates staff accounts, sets up directorates, job roles and subjects, unlocks and resets accounts. | Organisation structure and account activity. Not test questions. |
| Examiner | Writes multiple-choice and true/false questions for job roles in their own directorate. | Their own questions; only the questions they wrote. |
| Exam Moderator | Reviews and approves questions, builds question sets, invites candidates, runs the directorate's tests. | Every question in their directorate. |
| Invigilator | Supervises the exam room on test day, helps anyone stuck, can give extra time. | The running test session for the candidates in the room. |
| Candidate | Sits the timed test on a computer and sees their mark at the end. | Their own test and result only. |

A directorate is one of ECG's main divisions, such as Customer Service or Information Technology. Each keeps its own questions and tests.

## Run

The canonical runbook is the repo root [README.md](../README.md). Start there for
clone, install, backend, frontend, verify and the local `.env` shape.

Quick local shape for the frontend alone:

```bash
cd frontend
npm ci
npm run dev
```

Starts on `http://localhost:3000`. The Vite dev server proxies `/api` and `/sanctum`
to the backend at `127.0.0.1:8000`, so the browser stays same-origin for Sanctum
cookies.

## Checks

Run the same checks CI runs, locally, before pushing:

```bash
cd frontend

npm run lint                 # ESLint — fails on any warning (CI mode)
npx tsc -b                  # TypeScript type-checking only (no build)
npm run test                # Vitest — run once (CI mode)
npm run build               # Type-check + production build into frontend/dist/
npm run preview             # Serve the built dist/ locally
```

For both halves at once, including backend Pint + PHPUnit:

```bash
cd tools
./verify.ps1
```

`verify.ps1` runs backend Pint + PHPUnit and frontend ESLint + `tsc -b` + Vitest
+ Vite production build, then the Playwright smoke suite, then prints a
pass/fail table and exits 1 if anything failed. The smoke step starts both dev
servers and needs Chrome plus a migrated backend database.

## Scaffolding vs app code

- `frontend/src/pages/candidate/` — candidate sign-in and quiz-taking flow.
- `frontend/src/pages/admin/` — admin console: dashboard, users, organisation structure, logs, account.
- `frontend/src/pages/` — shared and role-specific pages: questions, question sets, quizzes, approvals, import.
- `frontend/src/components/` — shared UI components.
- `frontend/src/api/` — typed fetches against `/api/v1` and `/sanctum`.

## Images in this README

The screenshots in this README come from the ECG roles and sign-in guide and from a
running local dev server:

- [docs/images/readme-login.png](../docs/images/readme-login.png) — staff sign-in card mockup.
- [docs/images/screenshot-staff-signin.png](../docs/images/screenshot-staff-signin.png) — staff sign-in card.
- [docs/images/screenshot-quiz-signin.png](../docs/images/screenshot-quiz-signin.png) — candidate quiz sign-in.
- [docs/images/readme-roles.png](../docs/images/readme-roles.png) — the five-role overview.

The full guide PDF lives at `docs/ECG Exam System — Roles and what they do (2).pdf`.

## Docs

- [Repo root README.md](../README.md) — setup, run, verify, local `.env`, troubleshooting.
- [backend/README.md](../backend/README.md) — backend install, `.env` table, migrations, production pointer.
- [deploy/DEPLOYMENT.md](../deploy/DEPLOYMENT.md) — production nginx + PHP-FPM runbook.
- [docs/api-reference.md](../docs/api-reference.md) — API overview.
- [SECURITY.md](../SECURITY.md) — roles, Sanctum, CSP headers, dependency security.
- [how-to-run.md](../how-to-run.md) — short pointer to this README.

## License

MIT. See [../backend/composer.json](../backend/composer.json).

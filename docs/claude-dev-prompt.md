# Prompt for Claude (dev agent) — ECG Training Centre Question Bank & Examination System

> **ARCHIVED SPEC (read-only history).** This is the original build prompt.
> Two things changed since it was written, and the delivered system follows
> the changes, not this text:
> 1. **Laravel 12** is used (the prompt says Laravel 11).
> 2. The exam-taking/candidate portal, exams, cohorts, blueprints and
>    training programs were **removed on purpose** in the "question bank"
>    release (migrations `2024_01_01_000027`/`000028`); question sets are
>    drawn from the approved bank and exported to Word instead.
>
> Current state of record: [`README.md`](../README.md),
> [`api-reference.md`](api-reference.md), [`DEPLOYMENT.md`](DEPLOYMENT.md).

Copy everything below the line into your Claude dev bot as its task prompt.

---

You are acting as a senior full-stack engineer. Build a complete, production-grade
web application called the **ECG Training Centre Question Bank & Examination
System**. Work autonomously, make reasonable engineering decisions where the
spec is silent, and clearly note any assumptions you make. Prefer complete,
working code over placeholders. After writing code, run builds/tests/linters
and fix any failures before considering a step done.

## 1. Purpose

The ECG Training Centre (a safety/electrical training centre, e.g. OSHA-aligned)
needs a system to:
- Centralize authoring of exam questions.
- Enforce a strict review/approval workflow before a question becomes part of
  the trusted question bank.
- Generate randomized exam papers from approved questions according to
  configurable blueprints (subject/topic/difficulty distribution).
- Run a candidate-facing examination portal (timed, auto-saved, auto-marked
  where possible).
- Maintain a full audit trail of all sensitive actions.

## 2. Stakeholders & roles

- **it-admin** — manages user accounts and system configuration only. No
  access to question content.
- **admin** — creates/edits questions within their assigned directorate.
- **superadmin** — reviews, approves/rejects questions, generates question
  sets and exams, scoped to their directorate.
- **candidate** — takes exams assigned to them.

Roles are enforced server-side only. The frontend may hide/disable UI based on
role, but must never be the sole gate — assume a hostile client.

## 3. Tech stack

- **Frontend:** React 18 + TypeScript, Vite, React Router v6, TanStack Query
  v5, React Hook Form + Zod, Tailwind CSS, Axios.
- **Backend:** Laravel 11 (PHP 8.2+), Laravel Sanctum (SPA cookie auth),
  Eloquent ORM, MySQL 8, Redis (cache + queues).
- **Testing:** PHPUnit/Pest (backend), Vitest + React Testing Library
  (frontend), optionally Cypress/Playwright for E2E.
- **CI/CD:** GitHub Actions — lint, test, build on every PR; deploy on merge
  to main.

Repository layout (monorepo):
```
backend/   Laravel API
frontend/  React SPA
docs/      ERD, API reference, runbook
.github/workflows/ci.yml
```

## 4. Domain model

Core entities (design all with Eloquent models, migrations, and foreign
keys with sensible cascade/restrict rules):

- **User** — id, name, email, password (hashed), role (`it-admin|admin|superadmin|candidate`), directorate_id (nullable), status, soft deletes.
- **Directorate** — organizational unit.
- **JobRole** — organizational/exam category within a directorate (e.g.
  "Power Systems Engineer"). **Important naming note:** do not call this
  table `roles` — that name collides conceptually with the `User.role` auth
  enum. Call the table/model `JobRole`/`job_roles` to avoid ambiguity.
- **TrainingProgram** → **Subject** → **Topic** — curriculum hierarchy used
  to categorize questions and drive exam blueprint distributions.
- **Question** — belongs to directorate, job role, program, subject, topic;
  has a `status` (`draft|pending|approved|rejected|archived`); has many
  `QuestionVersion`s; points to a `current_version_id`.
- **QuestionVersion** — immutable snapshot of question content: text, type
  (`mcq|true_false|essay`), options (JSON for mcq), correct_answer, marks,
  difficulty (`easy|medium|hard`), explanation, created_by.
- **Approval** — links a reviewer to a question_version with a decision
  (`approved|rejected`) and optional comment.
- **GeneratedSet** / **GeneratedSetQuestion** — ad-hoc randomized question
  sets by job role (not yet a full exam).
- **ExamBlueprint** — defines total_questions and a distribution config
  (JSON: subject/difficulty targets) for an exam.
- **Exam** — scheduled assessment: program, cohort, name, duration_minutes,
  pass_mark, status (`draft|published|closed`).
- **ExamQuestion** — frozen snapshot of which question_version_ids belong to
  a generated exam. Once generated, this must never change even if the
  source question is edited/re-approved later.
- **ExamAttempt** — a candidate's attempt: started_at, submitted_at, status
  (`in_progress|submitted|graded`), score, percentage, result (`pass|fail`).
- **AttemptAnswer** — candidate's answer per question in an attempt;
  is_correct and marks_awarded computed on marking.
- **AuditLog** — actor, action, entity_type/id, old_values/new_values (JSON),
  ip_address, user_agent, timestamp. Write one on every state-changing action
  (question submit/approve/reject, exam generate/publish, user creation,
  login failures).

Enforce referential integrity via DB foreign keys (not just app-level
checks) — e.g. a question's `job_role_id` must belong to the same
`directorate_id` as the question itself.

## 5. Core workflows

**Question lifecycle:**
`draft` → `submit` → `pending` → (`approve` → `approved`) | (`reject` →
`rejected`, requires comment, author can edit and resubmit). Every approval
creates/locks a `QuestionVersion`; editing an already-approved question
creates a *new* version rather than mutating history. Only `approved`
questions are selectable for question sets or exams.

**Randomized generation:**
- Ad-hoc: `POST /question-sets/generate { job_role_id, question_count }` —
  validates pool size first; if insufficient, return a clear 400 error
  (e.g. "Requested: 20, Available: 12") rather than a partial set.
- Blueprint-driven: `POST /exam-blueprints/{id}/validate` checks whether the
  approved pool satisfies the subject/difficulty distribution and reports
  shortfalls per category; `POST /exam-blueprints/{id}/generate` performs the
  actual random selection inside a DB transaction (guard against concurrent
  double-generation — use locking or a uniqueness constraint and document
  the choice) and writes a frozen `exam_questions` snapshot.

**Exam taking:**
Candidate starts an attempt, answers are autosaved via periodic calls, a
timer enforces `duration_minutes` and auto-submits on expiry, and the
candidate-facing API must **never** return `correct_answer` or `explanation`
for any question. Submission triggers auto-marking for objective question
types; essay questions require a manual marking workflow (reviewer scores,
`marks_awarded` set, result recalculated).

## 6. API conventions

All endpoints under `/api/v1`, Sanctum SPA auth (cookie + CSRF), consistent
envelope:
```json
// success
{ "success": true, "data": {}, "message": "optional" }
// error
{ "success": false, "message": "description", "errors": {} }
```
Use proper HTTP status codes (200/201/400/401/403/404/422/500). Validate all
input server-side via Form Request classes. Authorize every action via
Laravel Policies scoped to the user's directorate — never trust client-side
role checks alone.

Key endpoint groups to implement: auth (login/logout/me), users (it-admin
only), directorates/job-roles, programs/subjects/topics, questions (CRUD +
submit/approve/reject), question-sets (generate/list), exam-blueprints
(store/validate/generate), exams (store/publish/results), attempts
(start/answers/submit/result).

## 7. Security requirements (OWASP Top 10 aligned)

- Access control enforced exclusively server-side via Policies; directorate
  scoping on every query that touches questions/exams/approvals.
- Eloquent/query builder with bound parameters only — no raw SQL
  interpolation.
- Passwords hashed via Laravel's `Hash` facade (bcrypt/argon2id).
- HTTPS required in production; secure/HttpOnly session cookies.
- Rate limit the login endpoint.
- Security headers middleware (HSTS, CSP, X-Content-Type-Options, etc).
- No secrets committed — `.env` files gitignored, `.env.example` provided
  with placeholders only.
- Audit log every sensitive mutation with actor, before/after values, IP,
  and user agent.
- Candidate exam payloads must never leak correct answers.

Flag explicitly in your output if you add any network-exposed endpoint
without authentication, so it can be reviewed.

## 8. Testing expectations

- Backend: PHPUnit/Pest feature tests covering the question approval
  workflow (including a non-superadmin getting 403 on approve), exam
  blueprint validation with an insufficient pool, and auth success/failure.
- Frontend: Vitest + Testing Library for form validation and
  permission-check hooks; at minimum, smoke-test the login form and a
  protected-route redirect.
- Run the actual test suite (`php artisan test`, `npm run test`) and fix
  failures — do not report success without running it.

## 9. CI/CD

Provide a GitHub Actions workflow (`.github/workflows/ci.yml`) that on every
PR: installs backend deps (`composer install`), runs backend lint
(`pint --test`) and tests (`php artisan test`) against a MySQL + Redis
service container; installs frontend deps (`npm ci`), runs `lint`,
`typecheck`, `test`, and `build`.

## 10. Deliverables checklist

- [ ] All migrations, models, enums, policies, services, form requests, API
      resources, controllers, and routes for the domain model above.
- [ ] Sanctum SPA auth wired end to end (backend config + frontend axios
      client with CSRF handling).
- [ ] React app with routing, role-based route guards, and all pages needed
      to exercise every workflow above (question editor, approval queue,
      blueprint builder, candidate exam-taking UI with timer/autosave).
- [ ] Seed data sufficient to log in and exercise the full question →
      approval → exam → attempt flow locally.
- [ ] README with concrete setup steps (`composer install`, `.env`,
      `php artisan migrate --seed`, `npm install`, `npm run dev`).
- [ ] CI workflow passing on a clean clone.
- [ ] Short write-up of any deviations you made from this spec and why.

Work incrementally: schema → backend domain logic → API layer → frontend →
tests → CI. Verify each layer builds/runs before moving to the next, and
run the full test suite at the end.

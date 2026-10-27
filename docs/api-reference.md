# API Reference

Base URL: `/api/v1`. Every endpoint answers JSON and uses the response
envelopes below. Verified against the running application on 2026-10-16
(routes: `backend/routes/api.php`).

## Authentication

Two modes:

| Mode | How | Use for |
|---|---|---|
| **SPA session (stateful)** | Sanctum cookie session + CSRF. First `GET /sanctum/csrf-cookie` (on the app domain, **not** under `/api/v1`), then send `X-XSRF-TOKEN` = the decrypted `X-XSRF-TOKEN` cookie on every state-changing request. Requests must carry a browser `Referer`/`Origin` header matching `SANCTUM_STATEFUL_DOMAINS` — browsers do this automatically; raw HTTP clients must set it (e.g. `Referer: http://localhost:3000`) or the request is treated as stateless and answers `401`. | The React frontend |
| **Bearer token (stateless)** | `Authorization: Bearer <token>` — personal access tokens for non-SPA clients. | Mobile / third-party integrations |

Sign-in is two-step (TOTP is mandatory for every account):

| Step | Endpoint | Notes |
|---|---|---|
| 1 | `POST /login` | `{ email, password }`. Rate-limited (`throttle:login`, keyed on email + IP, `LOGIN_THROTTLE`, default 5/min). After `LOGIN_MAX_ATTEMPTS` consecutive failures the account locks (`423`-style message; Superadmin (IT) unlocks via `POST /users/{id}/unlock`). On success returns a short-lived `challenge_token` — **no session yet**: `{ two_factor_required: true, setup_required, passkey_available, totp_available, challenge_token, expires_in }`. |
| 2a | `POST /login/two-factor/setup` | `{ challenge_token }` — first sign-in only. Returns QR code (SVG data URI), base32 `secret`, `account`, `issuer`. Throttled (`throttle:two-factor`). |
| 2b | `POST /login/two-factor` | `{ challenge_token, code }` — completes sign-in, starts the session, returns `{ user: {...} }`. Wrong codes consume attempts; repeated failures lock the account. |

Authenticated session endpoints (middleware `auth:sanctum` + `active` +
`session.current`):

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/logout` | Invalidates session. |
| GET | `/me` | Current user profile + role. |
| POST | `/me/password` | `{ current_password, password, password_confirmation }` — replaces a temporary password. Only accepted while `must_change_password` is true. |

Everything below additionally requires the temporary password to have been
replaced (middleware `password.changed`; until then those routes answer
`403` with `"code": "password_change_required"`).

Token lifetimes: bearer tokens expire after `SANCTUM_TOKEN_EXPIRATION`
(default 8 hours). Password/authenticator resets bump `users.session_version`,
which signs every other session out on its next request
(`401` + *"You were signed out because your password or authenticator was
reset."*).

## Response envelopes

Success:
```json
{ "success": true, "data": { }, "message": "Optional message." }
```

Error:
```json
{ "success": false, "message": "Error description", "errors": { } }
```

Validation failures use `422` with `errors` keyed by field; missing/unauthorized
resources use `403`/`404` with the envelope above; CSRF failures return `419`.

### Paginated lists

All list endpoints add top-level `meta` (and `links` where noted). Two shapes
exist, so read the right one:

**Flat shape** — `data` is the row array (resource-collection endpoints):

```json
{ "success": true,
  "data": [ { "id": 1, "...": "..." } ],
  "meta": { "current_page": 1, "from": 1, "last_page": 1, "per_page": 15, "to": 1, "total": 1 },
  "links": { "first": "…", "last": "…", "prev": null, "next": null },
  "message": "" }
```

Used by: `/users`, `/questions`, `/questions/approval-queue`,
`/question-sets`, `/admin/activity`, `/admin/sign-ins` (the two admin-console logs
omit `links`).

**Embedded shape** — `data` is the paginator object itself (raw-paginator
endpoints), so rows live at `data.data`:

```json
{ "success": true,
  "data": { "current_page": 1, "data": [ { "id": 1 } ], "last_page": 1, "total": 1, "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 },
  "links": { "first": "…", "last": "…", "prev": null, "next": null },
  "message": "" }
```

Used by: `/directorates`, `/directorates/{id}/roles`, `/subjects`,
`/departments`.

Common list parameters: `page`, `per_page` (capped at 100 for regular lists,
500 for the short reference lists above).

## Superadmin (IT) console (`role:superadmin` only)

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/admin/dashboard?days=7` | Totals, sign-in stats, 7/14/30/90-day series, 2FA setup progress, locked users, recent activity. |
| GET | `/admin/activity?page&per_page&search` | Audit-log feed (paginated, flat shape). |
| GET | `/admin/sign-ins?page&per_page&result=failed` | Sign-in history; `result=failed` filters failures. |
| GET | `/admin/organisation` | Organisation tree (directorates → job roles → subjects with **counts only** — Superadmins (IT) never receive question content). Backed by the `organisation.tree` cache, rebuilt on every change. |

## Users (management: Superadmin (IT); list also open to exam moderator/examiner)

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/users` | Paginated (flat). Filters: `role`, `status` (`active`/`inactive`/`pending`/`locked`), `directorate_id`, `search` (name/email/staff id). Adds `counts` per role for the tabs. |
| POST | `/users` | `{ name, email, password, role, directorate_id?, staff_id?, status? }`. `directorate_id` required unless role is `superadmin`. Password follows the platform password policy (breach check against Have I Been Pwned enabled by default). Issues a temporary password flow (`must_change_password`). |
| PUT | `/users/{id}` | Update profile/role/directorate/status (self-service limited to own profile; cannot escalate own role). |
| DELETE | `/users/{id}` | Soft delete (not yourself). |
| POST | `/users/{id}/unlock` | Clears login lockout. |
| POST | `/users/{id}/reset-password` | `{ password }` → temporary password; signs the user out everywhere (session_version bump). |
| POST | `/users/{id}/reset-two-factor` | Drops the enrolment (lost phone); signs the user out everywhere; they re-enrol at next sign-in. |

## Directorates & job roles

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/directorates` | Paginated (embedded shape, up to `per_page=500`). |
| POST | `/directorates` | `{ name, description? }` — Superadmin (IT) or exam moderator. |
| GET | `/directorates/{id}` | |
| PUT | `/directorates/{id}` | Superadmin (IT) or exam moderator. |
| DELETE | `/directorates/{id}` | Superadmin (IT) only. |
| GET | `/directorates/{id}/roles` | Job roles of the directorate (embedded shape). |
| POST | `/directorates/{id}/roles` | `{ name, description? }` — unique per directorate. |
| PUT/DELETE | `/directorates/{id}/roles/{role}` | Delete: Superadmin (IT) only. |

## Departments (Superadmin (IT) only for mutation)

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/departments` | Paginated (embedded shape) with `directorate` loaded. |
| POST | `/departments` | `{ directorate_id, name, code, description?, status? }` — `code` unique (max 32). |
| PUT | `/departments/{id}` | |
| DELETE | `/departments/{id}` | |

## Subjects

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/subjects?job_role_id=` | Paginated (embedded shape); filter by job role. Viewable by every authenticated role (dropdown data). |
| POST | `/subjects` | `{ job_role_id, name }` — Superadmin (IT) or exam moderator; unique within the job role. |
| PUT | `/subjects/{id}` | Superadmin (IT) or exam moderator. |
| DELETE | `/subjects/{id}` | Superadmin (IT) only. |

## Questions (examiner + exam moderator with a directorate; Superadmins (IT) get 403)

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/questions` | Paginated (flat). Filters: `status`, `job_role_id`, `subject_id`, `difficulty`, `search`, `page`, `per_page`. Examiners see only their own; exam moderators their directorate's, except other people's drafts (a draft is only ever visible to its author). |
| POST | `/questions` | Creates in `draft`. Fields: `directorate_id` (must equal the author's), `job_role_id` (inside it), `subject_id` (inside that job role), `question_text` (refused with 422 if the job role already has the same question - see the duplicate rule in CHANGES.md), `question_type` (`mcq`/`true_false`), `options[]` (`{key,text}` — required for mcq), `correct_answer`, `difficulty` (`easy`/`medium`/`hard`), `explanation`. |
| GET | `/questions/{id}` | Includes `current_version`, job role, subject, creator. 403 for someone else's draft. |
| PUT | `/questions/{id}` | Same shape. A change creates a new `question_versions` row (an unchanged save does not). Editing an approved/rejected question sends it back to `draft` when the author edits it, or to `pending` when an exam moderator edits someone else's. |
| DELETE | `/questions/{id}` | Allowed for whoever may edit it (history-preserving; use `archive` for examiner control). |
| POST | `/questions/{id}/submit` | `draft` → `pending` (author only). |
| POST | `/questions/{id}/approve` | **Exam moderator, own directorate only.** Locks the version, writes `approvals`. |
| POST | `/questions/{id}/reject` | Same rule; `{ comment }` **required**. |
| POST | `/questions/{id}/archive` | Exam moderator: pull an approved/rejected question out of the active pool. |
| POST | `/questions/{id}/restore` | Put an archived question back. |
| GET | `/questions/pipeline` | One-shot board payload: counts per status (draft/pending/approved/rejected/archived), total, and samples for draft/pending/rejected. |
| GET | `/questions/approval-queue` | Pending questions of the reviewer's directorate (paginated, flat). Route is declared before the `{question}` wildcard on purpose. |

### Bulk import from Word

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/questions/import/template` | Sample `.docx` (streams a file, not JSON). |
| POST | `/questions/import/preview` | `multipart/form-data`: `file`, `job_role_id`, `subject_id`, `marks`, `difficulty`. Parses and reports what it understood — **saves nothing**. Returns `{ questions[], summary: { total, ready, with_problems } }`. |
| POST | `/questions/import` | `{ job_role_id, subject_id, questions[] }` — saves only the confirmed questions; each goes straight to `pending`. |

Authorization for all three: `QuestionPolicy::create` (admin/exam moderator of
their directorate).

## Question sets (exam moderator, own directorate)

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/question-sets/generate` | `{ job_role_id, subject_id?, count }` — `job_role_id` must be in the reviewer's directorate; `count` 1–200. Draws approved questions at random; **422** with a clear message when the pool is too small. Result freezes `question_version_id` per row. |
| GET | `/question-sets` | History (paginated, flat), newest first. Optional `?job_role_id=` lists one job role's sets (used by the quiz form). |
| GET | `/question-sets/{id}` | Set with job role, generator and frozen question versions (incl. answer key). |
| GET | `/question-sets/{id}/export` | Word document: question paper + answer key on its own page (streams a file). |

Example insufficient-pool error:
```json
{
  "success": false,
  "message": "Insufficient approved questions for role. Requested: 20, Available: 12.",
  "errors": []
}
```

## Quizzes (exam moderator, own directorate)

A recruitment quiz is built on a drawn question set. Examiners and
Superadmins (IT) get **403**. Candidates, access codes and attempts come in
later updates.

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/quizzes` | Paginated, latest opening first. Each has `status` (`scheduled`, `open`, `closed`), `candidates_count` and `started`. |
| POST | `/quizzes` | `{ title, instructions?, job_role_id, question_mode, generated_set_id?, draw_counts?, subject_id?, opens_at, closes_at, duration_minutes, pass_mark_percent? }`. `question_mode` `set` (default): the same paper for everyone, `generated_set_id` required, a set drawn for that job role in the moderator's directorate. `random`: a different paper for each candidate, drawn when they start (least-used questions first, shuffled); `draw_counts {easy, medium, hard}` required (1–200 in total, no more of a difficulty than the bank has approved, **422** per difficulty otherwise), `subject_id` optional (a subject of the job role). Then: `closes_at` after `opens_at` and in the future; `duration_minutes` 1–300 and no longer than the window; `pass_mark_percent` 1–100, default 80. |
| GET | `/quizzes/{id}` | One quiz with job role, question set summary and creator, and `results {started, submitted, passed, average_percent}`. |
| PUT | `/quizzes/{id}` | Same fields. Once a candidate has started, the job role, the questions (mode, set, counts, subject), time allowed and pass mark can't change (**422**); the name, instructions and window still can. |
| DELETE | `/quizzes/{id}` | **422** once a candidate has started. |

Audit actions: `quiz.created`, `quiz.updated`, `quiz.deleted`.

### A quiz's candidates

Added from an Excel (`.xlsx`) or `.csv` list: a heading row with **Name** and
**Email** (Phone and Staff ID optional; any order; spellings like "Email
Address", "Full Name", "Mobile", "Staff No" are recognised), then one
candidate per row. A candidate is one person per email across all quizzes.
The list can't change once the quiz has closed (**422**). Access codes are
not created here; each is made when its email is sent.

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/quizzes/{id}/candidates` | Paginated, by name; `?search=` matches name, email or staff ID; `?result=` is `submitted`, `passed`, `failed`, `in_progress` or `not_started`. Each row: `candidate {name, email, phone, staff_id}`, `email_status` (`not_sent`, `queued`, `sent`, `failed`), `started`, `submitted`, `result {score, max_score, percent, passed, started_at, submitted_at, submitted_via}` (null until submitted). Attempts whose time ran out are submitted first. |
| GET | `/quizzes/{id}/results/export` | Excel workbook: every candidate with status, score, out of, percent, result, started, submitted, submitted by (Candidate / Time ran out). Audit `quiz.results_exported`. |
| GET | `/quizzes/{id}/candidates/template` | Empty Excel list with the headings (every column formatted as text, so phone numbers keep their leading 0). |
| POST | `/quizzes/{id}/candidates/preview` | `multipart/form-data`: `file` (.xlsx or .csv, max 5 MB, max 2000 rows). **Saves nothing.** Returns `{ candidates[]: {row, name, email, phone, staff_id, errors[], known}, summary: {total, ready, with_problems} }`. Problems: missing name or email, invalid email or phone, same email twice in the file, already on this quiz. `known` = already a candidate from an earlier quiz. |
| POST | `/quizzes/{id}/candidates` | `{ file_name?, candidates[]: {row?, name, email, phone?, staff_id?} }`. Every row is checked again (**422** listing "Row N: ..." problems; nothing is added). A known candidate's name is updated, and their phone / staff ID when given. |
| DELETE | `/quizzes/{id}/candidates/{invitationId}` | **422** once that candidate has started. The person's record is kept. |

Audit actions: `quiz.candidates_added`, `quiz.candidate_removed`.

### Access codes by email

Each code (8 characters, e.g. `K7PM-Q2XD`, no 0/O/1/I/L) is made as its
email is sent and stored only as a hash. A new code replaces the old one only
once its email has gone, so a failed resend never takes away a working code.
Emails go through the queue (`SendQuizAccessCode`); a failure sets
`email_status` to `failed` with the mail server's reason in `email_error`.
Not allowed once the quiz has closed (**422**).

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/quizzes/{id}/candidates/send-codes` | Emails a code to every candidate whose status is `not_sent` or `failed` and who hasn't started. Returns `{ queued }`; **422** when there is nobody to send to. The quiz shows `codes_to_send` and `codes_sending` counts. |
| POST | `/quizzes/{id}/candidates/{invitationId}/resend` | A new code for one candidate; clears their wrong-code count. **422** once they have started. |

Audit actions: `quiz.codes_sent`, `quiz.code_resent`.

### Test day (exam moderator)

`{ minutes }` is 1–240. Each is recorded in the audit log.

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/quizzes/{id}/candidates/{invitationId}/extra-time` | `{ minutes }`: added to the deadline of someone sitting the quiz (counted from now if their time has just run out). **422** before they start or after they submit. Audit `quiz.extra_time`. |
| POST | `/quizzes/{id}/candidates/{invitationId}/reopen` | `{ minutes }`: undoes a submission: the mark is cleared, saved answers are kept, the deadline becomes now + minutes; they sign in again to carry on (also after the quiz has closed). **422** if not submitted. Audit `quiz.attempt_reopened` (with the old mark). |
| POST | `/quizzes/{id}/candidates/{invitationId}/show-code` | A new access code, returned once (`{ code }`) for the moderator to read out; the old code stops working and a wrong-code block is lifted. **422** after submitting. Audit `quiz.code_shown`. |
| POST | `/quizzes/{id}/extend` | `{ minutes }`: the quiz closes later (from now if it has closed). Audit `quiz.extended`. |

The candidate list also gives, per row, `blocked` (5 wrong codes) and, while sitting it, `live { answered, questions, deadline_at, last_seen_at, extra_minutes, reopened }`.

## Quiz candidates (public sign-in page `/quiz`)

Candidates are not users. They sign in to one quiz with their email and the
emailed code; the browser's cookie session (Sanctum stateful request, so call
`/sanctum/csrf-cookie` first) then holds that invitation and a token. A
sign-in on another computer replaces the token, which signs the first one
out. Rate limits count per candidate (and per email for sign-in), not per IP,
so a lab sharing one address doesn't block itself.

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/candidate/sign-in` | `{ email, code }` (code in any case, with or without the dash). **422** with `errors.code`: wrong email or code (same message for both); "Too many wrong codes" after 5 in a row (blocked until a new code is sent); quiz not open yet (says when it opens); quiz closed (someone already sitting it can still sign in to finish). After submitting, signing in again shows the result while the quiz is open (an attempt whose time ran out is marked first); once it has closed, **422**. Throttled 10/min per email. |
| GET | `/candidate/session` | `{ candidate {name, email}, quiz {title, job_role, instructions, opens_at, closes_at, duration_minutes, question_count, pass_mark_percent, status}, attempt {state: not_started / in_progress / submitted, deadline_at} }`. **401** with `code: signed_out` or `signed_in_elsewhere`. |
| POST | `/candidate/sign-out` | Ends the candidate session. |
| POST | `/candidate/attempt` | Starts the quiz: deadline = now + time allowed; every question of the set is copied in, in the set's order. Calling it again resumes (same deadline, saved answers). **422** if the quiz isn't open (a candidate already in it can still finish after the closing time) or has no questions. Returns the same as GET. |
| GET | `/candidate/attempt` | `{ quiz {title, duration_minutes}, attempt {started_at, deadline_at, submitted_at, server_now}, result (as from submit, or null), questions[] {position, question_text, question_type, options[] {key, text}, answer, change_number} }`. Never the correct answer or explanation. True/false questions get options `true` / `false`. **404** `code: not_started`. |
| POST | `/candidate/attempt/submit` | Hands the quiz in and marks it: one mark per correct answer against the frozen question version; stores `score`, `max_score`, `percent`, `passed` (percent ≥ the quiz's pass mark). Returns `{ submitted_at, score, max_score, percent, passed, pass_mark_percent }`; submitting again returns the same result. After the deadline it counts as `time_up`, submitted at the deadline. |
| GET | `/candidate/attempt/clock` | `{ deadline_at, submitted_at, server_now }`: the deadline as it stands (a moderator may have added time). The quiz page asks every 30 s and just before handing in at zero. |
| GET | `/candidate/attempt/review` | Only after submitting (**403** `code: not_submitted` before): `{ result, questions[] {position, question_text, question_type, options, answer, correct_answer, is_correct, explanation} }`. Shown on screen only. |
| PUT | `/candidate/attempt/answers/{position}` | `{ answer (option key, or null to clear), change_number }`. Saved only if `change_number` is higher than the stored one (an older save arriving late returns `ignored: true`). **422** `code: time_up` after the deadline (+30 s grace) or `submitted`; **422** for an answer that isn't one of the question's options. |

## What this API does NOT have (by design)

This release is a **question bank**: there are no exam/candidate/attempt
endpoints, no `/exams`, no `/attempts`, no cohorts — those tables and routes
were removed by migrations `2024_01_01_000027` / `000028` (see
`docs/DEPLOYMENT.md`). There is also no self-service password-reset endpoint:
recovery is Superadmin (IT)-driven (`POST /users/{id}/reset-password`).

## Security notes

- Candidate-facing payloads no longer exist; question payloads with
  `correct_answer`/`explanation` are served only to the author and their
  directorate's exam moderators — every other role gets `403` (and the denial is
  written to `audit_logs`).
- Superadmin (IT) console endpoints return **counts only**, never question content.
- All mutating actions that affect question/exam-independent state (question
  CRUD, lifecycle transitions, auth events, question-set generation, account
  resets) are written to `audit_logs` (actor, action, entity, before/after,
  IP, user agent).
- Policies scope access by `directorate_id` (and authorship for examiners); a
  reviewer can only see/approve questions within their own directorate.
- Rate limits: login (`LOGIN_THROTTLE`), two-factor endpoints
  (`throttle:two-factor`), everything else under `/api` via the `api`
  limiter (`API_THROTTLE_PER_MINUTE`, default 60).
- Security response headers (HSTS, nosniff, DENY framing, restrictive CSP,
  etc.) are applied by `App\Http\Middleware\SecurityHeaders`.

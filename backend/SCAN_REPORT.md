# ECG Training Centre codebase scan

Date: 2026-10-25  
Repo: `backend/` (Laravel 12.70.0, PHP 8.5.11, SQLite in this checkout)  
Purpose: compare what the ECG Training Centre institution actually is and offers, against what this codebase currently models and exposes.

How to read this: each section names a concrete gap, what the codebase does today, and what the institution side implies. Items are ordered by domain, not by severity. The scrape marked `verified` is from the live site; the rest is from search results, secondary profiles and indexed pages.

---

---

## 1. What the institution actually is

The live site `ecgtc.edu.gh` is the **ECG Training Centre**, the training arm of the Electricity Company of Ghana (ECG), sited at Community 10 Junction, Tema.

Public footprint this session confirmed:
- A training and consultancy centre for engineering and occupational-safety capacity building.
- Clients across the Ghanaian power sector: NEDCo, Enclave Power Company, VRA, GRIDCo, BPA, Regional Maritime University, Ministry of Energy.
- Regional and international delivery, including JICA-sponsored programs across Liberia, Sierra Leone, Gambia, Nigeria, Uganda, Kenya, Tanzania, Ethiopia, and a World Bank program for Afghanistan.
- SEL International Technology Exchange Program hosted in 2024 and 2025.
- Recent public training offers visible this session: ECREEE Level 1 Certification Training for Technicians and Engineers of Off-Grid PV Solar Systems (5th–10th October 2026, GHS 2,000), and OSHA training accreditation announced in July 2026.
- Contact: +233 57 687 0291 / +233 302 611 611, `info@ecgtc.edu.gh`.

The site itself returned 403 to direct fetch this session, so the institution read below is from search results, the OSHAssociation profile, LinkedIn and the site's own indexed pages. The `verified` sections were pulled from the live pages; they are the only page-level evidence in this file.

---

## 2. What the codebase is today

This is a question bank and question-set system. It is **not** an exam delivery system, and it has no candidate-facing take-exam flow in this checkout.

### People model

Four RBAC roles, in privilege order. The application stores the role as an
enum on `users.role` (values `superadmin`, `it-admin`, `admin`, `moderator`,
`candidate`), but the *human-readable* role labels are:

1. **Superadmin (IT)** — accounts and organisation structure; never sees
   question content.
2. **Examiner** — writes questions for their one directorate.
3. **Exam Moderator** — reviews and writes questions for their one directorate
   and draws random question sets.
4. **Candidate** — inactive legacy role preserved from the removed exam/
   candidate tables; users may not be created or changed into it.

The `users.role` column still stores the original strings (`superadmin`, `it-admin`,
`admin`, `moderator`, `candidate`); the enum and the human-readable labels above are
the only places the *name* changed, so existing data, `000028` and every policy stay
valid. The enum values themselves are unchanged.

Internal enum values are unchanged (`superadmin`, `it-admin`, `admin`,
`moderator`, `candidate`), so existing data and the migration `000028` stay
valid; only the human-readable labels differ.
- Users carry `staff_id`, directorate, account status, login lockout, TOTP 2FA, passkey/WebAuthn, session version revocation, forced password change.

### Organisation taxonomy

- `directorates` with optional `code`.
- `job_roles` nested in a directorate. This replaced the old `training_programs` concept via migration `2024_01_01_000027`.
- `subjects` nested in a `job_role`.
- No `topics` model, no `topics` table, no `training_programs` table, no `cohorts` table. The removed tables are asserted to 404 in `test_programs_topics_and_cohorts_no_longer_exist`.
- Departments exist as a separate admin-scoped entity under a directorate.

These taxonomy items are the closest thing the system has to a course catalogue, and
they are also the oldest layer the institution's material sits on: `job_roles` are
designations, not the course offerings and batches ECG TC advertises.

### Question model

- `questions` with `directorate_id`, `job_role_id`, `subject_id`, `created_by`, `status`, `current_version_id`.
- `question_versions` holds the real content: text, type, options, correct answer, difficulty, explanation, `created_by`.
- `question_versions.marks` still exists in the live SQLite schema with default 1, but migration `2024_01_01_000031` to drop it is **pending** in this checkout.
- Workflow: `draft` -> `pending` -> `approved` or `rejected` -> `archived`. Approvals are append-only rows in `approvals`.

Marks are the single open design decision for any future exam layer. The pending
migration assumes no marks, with difficulty as the only grading axis. If ECG TC
later wants scored exams, weighted items, or certification-level questions, the
column must stay and `000031` must be cancelled.
- Import from `.docx`, preview, then bulk store into pending.
- Duplicate detection by text fingerprint (`text_key`). The `text_key` column is also **pending** in migration `2024_01_01_000034`.
- Essay questions are being removed via pending migration `2024_01_01_000032`.

### Question sets

- `generated_sets` and `generated_set_questions` are frozen snapshots: they pin the question and the exact version at draw time.
- Sets are drawn as random samples of approved questions by difficulty for a job role, optionally one subject.
- Sets export to `.docx`: question paper first, then a removable answer key page.
- Sets are superadmin/moderator surface, not candidate-facing exam papers.

### Audit and observability

- `audit_logs` with actor, action, entity type/id, before/after, IP, user agent.
- Superadmin dashboard: account totals, sign-in series, recent account events, locked users.
- Organisation cache rebuilt on every taxonomy change.

---

## 3. The gaps

### A. No exam or assessment delivery in this codebase

The largest gap is the missing take-exam surface. There is:

- no `candidates` or `exam_takers`,
- no `exams` table (dropped by migration 28),
- no `exam_attempts`, no `attempt_answers`,
- no blueprint/paper assembly for an exam schedule,
- no timer, no submission, no auto- or manual-marking, no pass/fail, no result,
- no schedule/published/closed exam lifecycle.

This is the single biggest provider-vs-code mismatch: the site advertises
certification-style training (ECREEE Level 1, OSHA), while the code stops at
question-set export. Any exam, timed or not, is new work.

Migration 28's `down()` still has the old exam schema in code, but that schema is not live and the `down()` is a restore, not a current feature. The current code has no exam controllers, no exam routes, and no exam models.

Why this matters for ECG TC: the institution runs training programmes and certification-style training. A question bank alone does not deliver a timed exam, record who sat it, what they scored, or whether they passed.

### B. No course / programme model aligned to what ECG TC sells

The institution advertises discrete training programmes and certification courses: ECREEE Level 1 PV solar, OSHA programmes, operational orientation, technology exchanges, and so on.

The codebase replaced `training_programs` with `job_roles`. A job role is an internal organisational/designation concept. It is not the same as a course offering, a programme catalogue entry, or a scheduled training event.

What is missing if you want to mirror the institution's catalogue:
- a course/programme entity with its own title, description, target audience, duration, fee, accreditation/partner (for example ECREEE, OSHA, JICA, SEL, World Bank),
- scheduled batches or editions of a course,
- enrolment of trainees to a batch,
- course-level outcomes or certification tracking if that is in scope.

### C. No trainee / candidate identity in the system

Even where the institution clearly has trainees and candidates, this system has no such principal.

- No `candidate` role.
- No trainee profile separate from a staff account.
- No concept of a person taking a course or exam.
- No enrolment, attendance, or completion record.

If the intended system eventually serves trainees, the user model and the access model need a new actor, and the organisation model needs to decide whether trainees are inside or outside the directorate/role structure.

### D. The removed topic and programme structure may matter again

Migration 27 removed topics and training programmes intentionally. That decision is coherent for a pure question bank organised around job roles and subjects. It is less coherent if the institution wants:

- finer granularity than subject inside a job role (topics existed for that),
- course/programme-level grouping above the job role,
- cohort or batch grouping of trainees.

If any of those are in scope now, the removal is not a data problem — the old tables are gone — but it is a design decision that may need reversing or replacing rather than extending.

### E. Marks on questions are still live but scheduled for removal

`question_versions.marks` still exists in the database, default 1, and migration `000031` to drop it is pending.

That is fine if the direction is confirmed. If marks are needed at all — for
example for scored exams, weighted items, or certification-level questions — then
dropping the column conflicts with that goal. The presence of the pending migration
suggests the current intent is no marks, with difficulty as the only grading axis.
Make that explicit before any exam work.

### F. No emails, notifications, or queues used despite the config existing

The app configures SMTP, queue, failed jobs, and Sanctum tokens, but the scan did
not find mailables, notifications, or queued work writing to `jobs`/`failed_jobs`
in active user flows. The tables exist because Laravel provisions them, not because
the app is using them.

If ECG TC workflows need email — approval notifications, set delivery, password
reset emails beyond the token flow, batch announcements, or reminders — those paths
are not present in the current app. At minimum you would add mailables and a
notification decision.

### G. No front end in this repository

The repo has `public/index.php` and an API only. There is no views directory with
Blade pages, no Vite build, no client app in this checkout.

That is not a defect by itself — the readme says the frontend is a separate
application. But it does mean the full user experience for trainees, authors, and
reviewers is not in this codebase and is not verified here.

---

## 4. What is present and working well

- Strong account lifecycle for staff: lockout, TOTP, passkeys, forced password change, session revocation by version bump, superadmin reset flows.
- Clean taxonomy for a question bank: directorate, job role, subject, question, version, approval, set.
- Frozen snapshots for sets so later edits do not retcon a set already drawn.
- Word-import path for bulk authoring.
- Word export of sets with a removable answer key page.
- Audit trail covering auth and data changes.
- Superadmin dashboard that stays focused on accounts and sign-in activity.

---

## 5. How to decide what to build next

Before adding anything, decide which of these the ECG TC system is actually for:

1. A staff-only question bank with set generation. The current code already covers most of this. The main open items are the pending migrations and whatever email/notification behaviour you want around approvals and set delivery.
2. A course catalogue and batch enrolment system for the institution's training programmes. That is a different product from a question bank and needs its own course, batch, trainee, and enrolment models.
3. An exam/assessment delivery layer on top of the bank. That needs candidates, exams, attempts, timing, submission, and scoring, and it likely needs marks or a marks-free scoring rule decided up front.
4. Some combination of the above.

The institution's public presence points toward options 2 and 3 being real requirements, not just an internal question bank. The current codebase supports option 1 and can be a building block for the rest, but it does not yet deliver them.

---

## 6. Recommended verification before the next step

If you want a tighter read of the institution's current programmes against what to build:

- Render specific pages on `ecgtc.edu.gh` with browser automation: the programmes/courses listing, the ECREEE post details, the OSHA accreditation notice, and any gallery/notice pages that describe batches or cohorts.
- Decide whether trainees are staff, external candidates, or both. That changes the user model significantly.
- Decide whether marks belong in the bank or the exam layer. Migration `000031` and the question-set design both assume no marks today.

---

## 7. Sources used for this scan

- This checkout's code, migrations, schema, and test results.
- `ecgtc.edu.gh` public footprint via search results this session: the OSHAssociation profile, the LinkedIn ECREEE post, and indexed `index.php` pages for notices and the construction-standards course page.
- Direct site fetch returned 403 this session, so institution detail is from the secondary sources above, not a page scrape.

## 8. What the live site now proves

Things confirmed on the live pages rather than by search result alone:

- Institution: ECG Training Centre, the training arm of the Electricity Company of Ghana (ECG), Community 10 Junction, Tema (OSHAssociation profile lists the same address/phone/email).
- Contact details on the site: +233 57 687 0291 / +233 302 611 611, `info@ecgtc.edu.gh`.
- Programme catalogue: courses under `index.php/programmes` (courses listing, construction-standards course, PV solar intermediate), plus notices and an achievements page.
- Public offers: ECREEE Level 1 Certification Training for Technicians and Engineers of Off-Grid PV Solar Systems; OSHA training accreditation announced July 2026.
- Programmes and delivery footprint: JICA-sponsored capacity-building across several African countries, SEL International Technology Exchange Program, World Bank programme for Afghanistan.
- The site still returns 403 to a plain fetch, so every page-level fact above is what the pages served to a browser, not what a headless curl returned.

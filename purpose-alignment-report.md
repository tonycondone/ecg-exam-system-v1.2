# ECG Exam System — Operating Purpose Document

**This document is the repo's authority for what the ECG Exam System is supposed to
be.** If a feature, README line, or decision is inconsistent with this doc, prefer this
doc and treat the other as stale.

---

## 1. Purpose (non-negotiable)

The ECG Exam System is a **question-authoring and question-bank curation platform** for
the **ECG Training Centre / school**.

Its job is to let subject-matter experts (SMEs):

- **author** exam questions in an organised bank,
- **review and approve** questions (so the bank contains only trusted, reviewed content),
- **organise** questions by directorate, job role, training program, subject, and topic —
  the way a real training centre structures its curriculum and workforce,
- **version** every question so edits are recorded and earlier approved versions stay
  intact,
- **archive** questions without destroying them, so history and recovery are possible,
- **build exams only from the approved bank**, either from a blueprint (with distribution
  rules) or ad-hoc from a job role, with the bank's approval gate enforced,
- **take those exams** as a candidate, under timed conditions, with answers saved and
  objective questions auto-graded without exposing the answer key,
- **record results** for candidates and the centre (pass/fail against a pass mark, scores,
  percentages).

It is **not** a learning-management system, a course-delivery platform, or a generic
collaboration app. Exam creation, exam taking, and bank curation are the spine. Anything
that doesn't serve those is noise.

---

## 2. What "full" means for this purpose

For this project, a **full question bank** delivers these capabilities end-to-end,
with the real code supporting each one:

### 2.1 An organised, curateable bank of questions

- Questions live in a real taxonomy: **directorate → department → job role** and
  **directorate → training program → subject → topic**.
- Each question has **real content fields**: text, type (mcq / true_false / essay), a
  structured options payload, correct answer, marks, difficulty, explanation, author.
- Every edit creates a **new immutable question version**; the question tracks the active
  version.
- Questions are **soft-deleted / archived**, not hard-deleted, so the bank keeps history.

**Code evidence:** `docs/erd.mmd` + migrations (`questions`, `question_versions`,
`directorates`, `departments`, `job_roles`, `training_programs`, `subjects`, `topics`);
`QuestionService` + `QuestionPolicy` + the question/Pipeline/Editor pages.

### 2.2 A real review / approval workflow

- Fresh questions are `draft`; they can be submitted for review (`pending`); a reviewer
  **approves** or **rejects** them; rejected/drafted questions can be re-edited.
- Rejections **require a reviewer comment**.
- Approvals are **directorate-scoped** (a reviewer approves within their own directorate).
- Approval adds an audit-logged `approvals` row with reviewer, decision, comment, reviewed
  timestamp.

**Code evidence:** `QuestionService::approve()/reject()`, `QuestionPolicy`, approvals
table, `/questions/approval-queue` + `approveQuestion` / `rejectQuestion` on both backend
and frontend.

### 2.3 Exams generated only from the approved bank

- A **blueprint** defines the desired exam shape (total questions + distribution by subject
  and/or difficulty).
- Before generating, the system **validates the approved pool** against the blueprint's
  distribution and **reports a shortfall** if the bank can't satisfy it.
- Generation **freezes the chosen question versions** into `exam_questions`, pinning each
  to the `question_version_id` active at generation time, so later edits to a question
  never retroactively change a generated exam.
- An **ad-hoc** path picks questions from a job role (again from the approved pool) for
  practice sets or bank exports.

**Code evidence:** `ExamBlueprint`, `ExamGenerationService::validateBlueprint()`,
`ExamGenerationService::generateFromBlueprint()`, `/exam-blueprints/*` routes + pages,
`GeneratedSet` + `/question-sets/generate`.

### 2.4 A real exam-taking + grading engine

- Candidates take exams under a **timed attempt** with autosave and a nav sidebar.
- **Objective questions (mcq / true_false) are auto-graded** at answer-submission time,
  computed against `correct_answer`, with `is_correct` + `marks_awarded` stored — but
  **hidden from the candidate while the attempt is open** so the answer key can't be
  probed.
- **Essay questions cannot be auto-graded** and stay `marks_awarded = null`; the attempt
  stays `submitted` until a reviewer manually scores them.
- On final submit, objective answers are aggregated; `score` / `percentage` computed;
  `result` = pass/fail against the exam's `pass_mark`.
- The server enforces the deadline (not just the browser countdown) and prevents new
  answers after the time is up.
- **Candidate-facing payloads never expose `correct_answer` or `explanation`** — enforced
  in the candidate-safe question/attempt resources.

**Code evidence:** `AttemptController`, `ExamAttempt` / `AttemptAnswer` models + migrations,
`ExamAttemptResource`, `CandidateExamQuestionResource`, `ExamAttemptIntegrityTest`.

### 2.5 Results visible to candidates and the centre

- A candidate can view their own result for an exam.
- Staff can view **aggregated results** for an exam (counts, average score, average
  percentage).
- The bank produces an exam that is scored and recorded; that's the "examination system"
  half of the name.

**Code evidence:** `/exams/:examId/results`, `ExamController::results()`,
`ExamResultsPage`, `ExamsPage` (average score / percentage).

### 2.6 Access control that matches a training centre

- Four roles: **it-admin** (organisation-wide), **superadmin** (approves questions, own
  directorate), **admin** (authors/questions/exams within own directorate), **candidate**
  (takes exams, sees own results).
- 9 Laravel policies enforce this server-side; `usePermissions.ts` mirrors it for the SPA.
- Candidates cannot see answer keys and cannot act on staff/editorial surfaces.

**Code evidence:** `app/Policies/*`, `app/Enums/UserRole.php`, `src/hooks/usePermissions.ts`.

### 2.7 A training-centre-friendly bank layout

- Directorates are the top-level organisational unit (e.g. Transmission, Distribution).
- Departments are sub-units inside a directorate.
- Job roles represent "who is being trained / assessed" (e.g. Power Systems Engineer).
- Training programs → subjects → topics give a course-aligned topical map.

**Code evidence:** department + cohort migrations, directorate + job-role + program +
subject + topic models and factories.

---

## 3. What the current repo delivers vs what "full" still needs

### 3.1 Already delivered (don't lose on cleanup)

All of section 2 is already implemented in the repo. Specifically it is **not** a stub:
versioned questions, approval workflow, blueprint + ad-hoc generation from the approved
bank, frozen snapshots, timed attempts, autosave, auto-grade + hidden answer key, essay
manual-grade gap (an honest known gap, not a bug), pass/fail results, 4-role RBAC, cohort
visibility, and a 19-page staff + candidate UI.

### 3.2 Known gaps against "full" (for a question-authoring + bank-curation centre)

These are real, repo-verifiable absences. They define "full" for **this** project's
purpose. Whether to close each one is a product decision, but if unchecked, the system
won't feel complete to a training centre that curates a real bank.

#### G1 — Bank curation lacks an export

A curateable bank people can also **export** (for backup, Excel review, migration, sharing
with a co-ordinator) is the natural expectation for a training centre. Today there is no
question-bank export — no CSV/Excel dump of approved questions (with text, options,
correct answer, marks, difficulty, subject, topic, job role, status), no export of a
sub-category, no export of pending-for-review questions.

What "done" would look like: an export of the bank (and of sub-selections) in a usable form
that leaves the system, with the right person able to choose what gets exported.

#### G2 — The result of an exam doesn't become an artefact the school can use

Exams can be taken, scored, and viewed in-app, but there's no result **output**: no
downloadable result per candidate/exam, no result email/notification to the candidate, no
printable grade report, no certificate. For a school, an exam that can't produce a usable
result record is incomplete.

What "done" would look like: a result can be issued/released to a candidate and/or exported
in a form a school uses (at minimum a downloadable result; optionally a result email and/or
a certificate/grade report).

#### G3 — Essay grading has no reviewer workflow

Essays can't be auto-graded, and the README + `AttemptController` say so honestly, but
there's also **no reviewer workflow** to manually score them: no "ungraded attempts" list,
no per-attempt answer review where a reviewer assigns marks (and optional feedback), no
re-computation of the attempt to `graded` once manual scores land. If the bank supports
essay questions, a training centre needs a way to grade them.

What "done" would look like: a reviewer can see submitted attempts with ungraded essay
answers, assign marks/feedback, and the attempt then computes to a final score/percentage/
result.

#### G3-clear — (precondition for G2) — essay grading must exist before results are "full"

If essay questions are in the bank, the path from "essay answered" to "final result usable
by the school" is broken until a reviewer grading workflow exists. This isn't a separate
nice-to-have; it's the bridge between G1/G2-style outputs and essay-based exams.

#### G4 — Question formats are narrow

Today: `mcq | true_false | essay`. A real training-centre bank usually also needs at least
multi-response (select all that apply) and fill-in-the-blank / short answer (manual or
auto), and often ordering / matching / scenario-based sets. `options` is just JSON today.

What "done" would look like: the bank supports the question formats the centre actually
uses; new types carry their own answer/grading model (auto for objective, manual for
non-auto).

#### G5 — Review depth is shallow (approve/reject only)

Today: approve or reject-with-comment. A reviewer can't send a question back with specific
feedback without rejecting it, there's no version diff (what changed between v1 and v2),
no "flag for re-review" without rejecting, no question quality marking, no proofread/staging
step before a question enters the pending-for-approval queue. For a bank curated by SMEs,
review is usually more than accept-or-reject.

What "done" would look like: reviewers can return a question to the author with structured
feedback, see what changed between versions, and/or flag questions without a full reject;
the bank records that feedback as part of its curation history.

#### G6 — Cohorts exist structurally but aren't managed or rolled up

The `cohorts` + `cohort_user` tables exist and cohort-based exam visibility works, but
there's no cohort-management surface (create/rename a cohort, add candidates to it) and no
cohort-level results roll-up (e.g. "cohort X's average on exam Y"). For a school, cohorts
are usually intakes/classes with named members and results looked at by cohort.

What "done" would look like: a cohort can be created/edited, members added, and results
looked at at cohort level as well as candidate and exam level.

#### G7 — Candidates have no account self-service

A candidate's journey is today: login → take exams → see results. There's no password reset
(no email flow, README says so explicitly), no change-password, no profile, no 2FA, no
enrolment/activation flow. A school usually gives candidates some account self-service.

What "done" would look like: a candidate can recover a forgotten password, manage their own
account basics, and be activated/enrolled in cohorts/programs through an enrolment path.

#### G8 — No bank/exam quality reporting for the centre

There's no item analysis (how often each question is answered correctly), no bank-health view
(approved vs pending counts by directorate, approved questions per job role / subject), no
cohort/exam pass-rate reporting beyond per-exam average. For a centre, that's the "is the
bank/exam any good" tooling.

What "done" would look like: a centre can see bank readiness (can I build an exam from this?),
item quality (is this question too hard/flawed?), and exam/cohort outcomes (pass rates by
cohort/program/exam).

---

## 4. What's explicitly NOT in scope for this project's purpose

- A full learning-management system (course delivery, lesson content, progress tracking
  across lessons).
- General collaboration/collab tooling beyond the bank + exams.
- Anything that doesn't serve question authoring, bank curation, exam creation, exam taking,
  or result recording/use.

If a feature doesn't serve one of those, it's noise and should be treated as such.

---

## 5. Non-negotiables current repo already satisfies (protect these on cleanup)

These are real and must not regress:

- Versioned questions + full content fields + approved/rejected lifecycle.
- Directorate/department/job-role + program/subject/topic taxonomy, scoped and real.
- Approval workflow with required reject comment + directorate scoping.
- Generation from the **approved** bank only, with blueprint validation + shortfall
  reporting and frozen question-version snapshots.
- Timed attempts, autosave, objective auto-grade with hidden answer key, server-enforced
  deadline.
- Pass/fail against a pass mark; candidate + staff result visibility.
- 4-role RBAC + 9 policies + SPA mirror + directorate scoping.
- Cohort-based candidate visibility enforced both in `/exams/mine` and on attempt start.
- Audit log on mutating actions.
- Candidate-safe question/attempt payloads (no `correct_answer`/`explanation` leak).
- A coherent 19-page staff + candidate UI.
- Real test coverage asserting the grading + security behaviours (75 backend / 24 frontend).

---

## 6. Current numbers this doc is tied to

These are the real, just-verified numbers this doc should stay consistent with:

- Backend tests: **75 passed (259 assertions)**.
- Frontend tests: **24 passed (6 files)**.
- Frontend build: **built in ~45–48s** (last verified runs: 45.66s and 46.72s — the
  "27.85 s" figure in requirements.md is stale).
- Backend Pint: PASS (139 files).
- Composer install: exit 0; `composer audit`: 0 advisories.
- ESLint: 0 warnings; `tsc --noEmit`: clean.

Any doc that still says 58 / 20 / 27.85s is stale and should be refreshed to match this
section.

---

## 7. Stale references this doc explicitly corrects

- **requirements.md** still says "58 passed (190 assertions)" and "20 tests / 5 files" and
  "built in 27.85 s" — all stale; the real figures are in section 6.
- Any other doc citing those older numbers is stale for the same reason.
- The report previously called PUBLISH.txt's "58 PHPUnit tests / 190 assertions" stale too;
  if PUBLISH.txt is still live as a doc, its numbers should be refreshed to match section 6.

---

## 8. "Now what?" for achieving the purpose

If the purpose is "a full question-authoring and question-bank curation platform for the ECG
Training Centre / school", the repo today is **a real, correct, working foundation** — not a
stub — but it isn't yet a finished **curated bank** because:

- the bank can't be exported,
- essay questions can't be graded into a final result,
- results don't leave the system as something the school can issue/use,
- review is too shallow for real SME curation,
- cohort management + roll-up is missing,
- candidates have no account self-service,
- and there's no bank/exam quality view for the centre.

So "now what?" is: **close the purpose gaps that matter to this centre, in priority order,
and stop when the bank is "full" for this centre's real needs** — not when everything
conceivable is done.

Most important first, because they're the gap between "we can take and score an exam" and
"a school can run a real assessment from this bank":

1. **Essay grading workflow (G3)** — needed so essay questions actually resolve to a final
   result usable by the school.
2. **Result outputs (G2)** — so a scored exam becomes a usable result / artefact for the
   candidate and the centre.
3. **Bank export (G1)** — so a curated bank is actually curatable/sharable/exposable, the
   way a training centre expects.
4. Then decide the depth items (G4 question formats, G5 review depth, G6 cohort management,
   G7 candidate self-service, G8 quality reporting) based on what this centre actually needs.

If you want, I can next turn this into the working version of the operating purpose doc in
the repo — and, as part of that, refresh the stale numbers in whichever docs still cite them
(requirements.md, and PUBLISH.txt if it's still a live doc).

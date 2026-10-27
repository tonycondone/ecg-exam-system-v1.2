# Changes: from secure sign-in to a question bank

A summary of everything changed in this round of work, starting from the
sign-in screen. The system is now a **question bank** for ECG: people write
questions for a job role, exam moderators approve them, and approved questions are
drawn into question papers. Exams and candidates have been removed.

How to deploy it: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

---

## 1. Signing in and account security

| Change | What it does |
|---|---|
| Staff ID | Accounts can carry an optional, unique staff ID |
| Lockout | 3 wrong attempts in a row lock the account, whichever computer or network they come from. The count never resets with time; only a Superadmin (IT) unlocks it (Users page, or `php artisan user:unlock <email>`) |
| Password policy | At least 10 characters with upper and lower case letters and a number, and not found in known data breaches (checked against Have I Been Pwned without sending the password) |
| Timing-safe sign-in | A wrong email takes as long to refuse as a wrong password, so nobody can tell which emails have accounts |
| Temporary passwords | Superadmins (IT) create accounts and reset passwords with a temporary password; the person must choose their own before they can do anything else |
| Forgot password | There is no self-service reset; the page tells people to ask their Superadmin (IT) |
| Two-factor sign-in | Required for everyone, using Microsoft Authenticator (or any authenticator app). A correct password only gets you to the code step; no session or token exists until the 6-digit code is verified. Secrets are encrypted, a code can't be used twice, and 3 wrong codes lock the account |
| Passkeys | Instead of typing the 6-digit code, people can confirm sign-in with a passkey (phone, fingerprint, face or Windows Hello). Same rules as the code: the password step only gives a challenge, failed passkey checks count towards the lockout, and a passkey-only account is never asked for a code (Tony Condone) |
| Lost phone | Superadmins (IT) can reset someone's authenticator (Users page, or `php artisan user:reset-2fa <email>`); this also removes their passkeys, and they set up a second step again at next sign-in |
| Sign-out everywhere | Deactivating or locking an account ends it immediately. Resetting a password or authenticator signs the person out on every device; replacing a temporary password keeps the current device and signs out the others. Works with database or Redis sessions |
| Rate limits | The whole API is throttled, with tighter limits on the password and code steps. Limits count per person (signed-in user, email, or sign-in attempt for the code/passkey step), so an office or exam hall sharing one IP doesn't block itself; per-IP limits are only high flood ceilings |

## 2. Look and feel

- The ECG design from the reference design (Poppins, ECG blue, white panels on a
  pale blue-grey page) across sign-in, two-factor, password change and the whole
  app.
- New sign-in screens: password, authenticator setup with a QR code, and a
  6-digit code entry that accepts paste.
- **Superadmin (IT) console**: dashboard (sign-ins chart, account totals, setup
  progress, recent activity, locked accounts), Users, Directorates, Job roles,
  Activity log, Sign-in history and Account settings.
- **Dark mode for every role** (moon button in the top bar or the account
  menu), covering the question pages, menus and dialogs; remembered per browser.

## 3. Organisation structure

- **Directorate → Job role → Subject → Question.** Training programs, topics and
  cohorts were removed.
- **Directorates page** is a list: one row per directorate with people, its
  exam moderator (red when there is none), and its job roles in a compact dropdown.
  Add or edit a directorate on its own page.
- **Job roles page** is a list: one row per job role with its directorate,
  question count, and subjects in a dropdown. Add or edit job roles and add
  subjects on their own pages, with the directorate and job role pre-selected.
- Names are unique where it matters (a job role within its directorate, a
  subject within its job role), and anything that still has questions can't be
  deleted.

## 4. Roles

Three roles, with the names agreed with Tony (migration `000035` renamed the
stored values: it-admin → superadmin, superadmin → moderator, admin → examiner).
Candidates were turned into deactivated examiners. A Superadmin (IT) creates
all three roles from the Users page (the first Superadmin on a new server comes
from `php artisan user:create-superadmin`). Nobody can change their own role.

| | Superadmin (IT) | Examiner | Exam moderator |
|---|---|---|---|
| Accounts, directorates, job roles, subjects | ✓ | | |
| Write questions (any job role in their directorate) | | ✓ | ✓ |
| See questions | never | only their own | all submitted ones in their directorate, plus their own drafts |

A **draft is private to whoever wrote it**, exam moderators included: nobody else
sees it, counts it on the dashboard or edits it until it is submitted. When an
exam moderator edits someone else's approved or rejected question it goes straight
back to Pending for approval; an author editing their own goes back to Draft.
Saving a question without changing anything no longer adds a version, and the
editor says "Changes saved." after a save.
| Approve or reject, archive or restore | | | ✓ |
| Question bank, question sets | | | ✓ |

## 5. Questions

- **Two types only: multiple choice and true/false.** Essay (written-answer)
  questions were removed: they can't be written, edited into or uploaded, and the
  ones that existed were deleted (sets that used one were renumbered, and a set
  left empty was removed).
- **Dashboard** for examiners and exam moderators: five stage cards (Draft, Pending
  review, Approved, Rejected, Archived) in the console style, with the list for
  the chosen stage underneath. The stage needing attention turns red.
- **Approving**: exam moderators approve or reject pending questions from an Actions
  dropdown on the dashboard and the Approvals page, or from buttons on the
  question itself. Rejecting asks for a reason the author sees.
- **Archive and restore** are on the question's own page.
- **Bulk upload from Word**: upload a `.docx` of numbered questions with options
  and answers ("Answer: B", the option's text, or a `*` on the right option).
  The system works out each question's type and answer and shows a preview; ready
  questions go straight to Pending review, ones it couldn't read are listed with
  the reason. Word's automatic numbering works. A sample document can be
  downloaded from the page.
- **No duplicate questions**: a job role can't hold the same question twice
  (letter case, spacing and the closing full stop or question mark are
  ignored). Writing, editing, bulk upload (questions already in the bank, or
  repeated in the same document) and restoring an archived question are all
  checked. Draft, pending and approved questions count; rejected and archived
  ones don't, so a rejected question can be rewritten. Examiners are only told
  "already in the bank", never which colleague's question it matches.

## 6. Question sets (exam moderators)

- Draw a random set of approved questions for a job role, optionally one
  subject, choosing **how many of each difficulty** (e.g. 30 easy, 15 medium,
  5 hard). The page shows how many approved questions each difficulty has, and
  refuses, naming every short difficulty, if the bank can't fill the request.
  The set runs easy first, then medium, then hard, and keeps the questions
  exactly as they were when drawn.
- **Download Word document**: the question paper (name and staff ID line,
  options, or True / False) with the answer key on its own page.
- **Questions have no marks.** Each question keeps a difficulty (easy, medium,
  hard), which is what sets are balanced by. Old Word uploads that still say
  "Marks: 2" are accepted; the line is skipped.

## 7. Speed and growth

- **Organisation cache**: the directorate/job role/subject tree is cached (Redis
  in production) and rebuilt immediately whenever anything it shows changes.
- **Database indexes** shaped like the busiest queries: a person's questions, a
  directorate's questions and approval queue, question-set draws, the activity
  log, sign-in history and "last signed in".
- **Pagination everywhere**: every list pages its rows, with as many rows per
  page as fit on the screen. The server caps a page at 100 rows (500 for the
  dropdown lists).
- **Sessions ready for Redis** in production (see the deployment guide).

## 8. Security audit (pull request #1, Tony Condone)

- `php artisan user:create-superadmin` creates the first Superadmin (IT) on a new
  server, asking for the password interactively so it never lands in shell
  history.
- The database seeder only creates demo accounts on local and test machines.
- Security headers moved out of `index.html` into the Vite server settings; in
  production the web server must send them (see the deployment guide, step 5).
- The frontend's API address defaults to `/api/v1`.
- Removed setup scripts, the troubleshooting and requirements write-ups, and a
  committed settings backup (`backend/.env.sqlite.bak`, an old development key
  and placeholder mail settings only).

## 9. Audit fixes (pull request #2, Tony Condone)

- A fresh clone works: Laravel's empty `storage/` folders are now in git.
- `php artisan test` runs the whole suite (the missing Unit suite was removed),
  and tests no longer depend on the machine's `.env`.
- Consistent formatting (Pint) and LF line endings for PHP (`.gitattributes`).
- The Departments page now shows its rows (the response was misread).
- `requirements.md` and `TROUBLESHOOTING.md` restored; READMEs, API reference and
  publishing notes rewritten for the question bank.
- The stale `vite.config.js` was removed, so only `vite.config.ts` is used.
- `@types/node` is now a frontend dependency, so `npm run build` works without
  any extra step.

## 10. Frontend package upgrades (security)

`npm audit` found 15 known vulnerabilities; 8 are fixed by upgrading:

| Package | From | To | Why |
|---|---|---|---|
| React Router | 6.26 | 7.18 | Open-redirect fix; the only one that reaches users' browsers |
| Vite (+ React plugin) | 5.4 | 7.3 | Dev server could leak files to a malicious site open in the same browser |
| Vitest | 2.1 | 5.0 | Two critical issues in the test runner |
| jest-dom | 6.9 | 7.0 | Needed for Vitest 5 (tests now load `@testing-library/jest-dom/vitest`) |

No app code changed. The other 7 findings are in Tailwind 3's build tools (they
only affect building, never the live app); see Known follow-ups.

**PHP itself (PHP2Shell, 23 Oct 2026).** PHP's 21 October security release fixed
two critical remote-code-execution flaws in every PHP version serving web
requests (CVE-2026-109618 and CVE-2026-109619), already being exploited.
- The app now requires a patched PHP: `composer.json` allows only 8.2.35+, 8.3.36+,
  8.4.27+ or 8.5.12+, and the app refuses to start below 8.2.35.
- Development moves to PHP 8.5.12; GitHub checks run the backend on both 8.2 and
  8.5. The checks could not run before (the workflows ci.yml calls were not
  callable); that is fixed, and the code-style check now passes.
- docs/DEPLOYMENT.md, README, how-to-run.md and requirements.txt state the
  minimum PHP version.

## 11. Database migrations in this round

| Migration | Change |
|---|---|
| `000023` | Staff ID on users |
| `000024` | Lockout counters |
| `000025` | Must-change-password flag |
| `000026` | Two-factor secret and replay protection |
| `000027` | Directorate → Job role → Subject; removes programs, topics, cohorts |
| `000028` | **Removes exams, blueprints and attempts; converts candidates. Not reversible: back up first** |
| `000029` | Query indexes |
| `000030` | Session version (sign-out after resets) |
| `000031` | Removes marks from questions (values are not kept) |
| `000032` | **Deletes essay questions**, fixing question sets that used them. Not reversible: back up first |
| `000033` | Passkeys table (`webauthn_credentials`) |
| `000034` | Question text fingerprint for the duplicate check (filled in for existing questions) |
| `000035` | Renames the stored roles: it-admin → superadmin (Superadmin (IT)), superadmin → moderator (Exam Moderator), admin → examiner (Examiner). Permissions unchanged; reversible |
| `000036` | Quiz tables (quizzes, candidates, invitations, attempts, answers). New tables only |
| `000037` | Candidate sign-in sessions on quiz invitations |
| `000038` | A different paper per candidate: quiz question mode, draw counts and subject |

## 12. Checks

- Backend: 186 tests. Frontend: 62 tests, lint and type checks clean.
- `backend/examples/` has small demo scripts (index speed demo, test question
  generator, sample set export); `test-files/` has sample Word documents.

## 13. Known follow-ups

- `npm audit` still reports 7 findings (5 high, 2 moderate), all in Tailwind 3's
  build tools. Fixing them needs Tailwind 4, which changes some default styles
  and needs Chrome/Edge 111+, Safari 16.4+ or Firefox 128+. Left on Tailwind 3
  until staff browsers are confirmed.
- An exam moderator can currently approve their own question.
- The README's architecture notes still describe the old exam features.

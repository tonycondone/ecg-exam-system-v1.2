# Privacy Notice

**ECG Training Centre - Question Bank and Examination System**

Last updated: 1 December 2026

> **Before publishing:** this notice is written from the code in this repository,
> but a few facts belong to ECG rather than to the code. Complete the items in
> [section 12](#12-contact-and-publishing-checklist), have the notice reviewed
> by ECG's legal/data-protection adviser, and add a link to it from the sign-in
> screen and the staff console. The placeholders are in square brackets.

## 1. Who we are

ECG Training Centre ("ECG", "we", "us") runs the Question Bank and Examination
System at [SYSTEM URL]. Staff use it to write and review questions and to run
recruitment tests; candidates use it to sit a timed test and see their result.

ECG Training Centre is the data controller for the personal data described in
this notice. Our address is [ECG TRAINING CENTRE ADDRESS]. Our data-protection
contact is [PRIVACY CONTACT NAME / EMAIL / PHONE].

This notice covers the Question Bank and Examination System only. It does not
cover other ECG websites or services, or a candidate's own email provider.

## 2. The short version

- We hold account details for ECG staff (name, work email, staff ID, role,
  directorate, sign-in security data) and application details for candidates
  (name, email, optional phone and staff ID, quiz answers and results).
- We use that data to run recruitment tests, manage staff access, mark papers,
  produce results and attendance reports, and keep the system secure.
- We send access-code emails through **Mailgun** and check new passwords
  against **Have I Been Pwned** using a five-character hash prefix. Those are
  the only third-party services the application code sends personal data to.
- We do **not** use advertising, analytics, tracking pixels, social login,
  payment processing, or sell personal data.
- Candidate names and contact details are anonymised **24 months** after the
  quiz closes (configurable). Security logs are deleted after **12 months**.
- You can ask us for a copy of your data, ask us to correct it, or ask us to
  delete or anonymise it. Section 9 explains how.

## 3. What we collect

### 3.1 Staff and administrator accounts

When ECG IT creates or updates a staff account, the system stores:

- your full name, work email address and, where used, ECG staff ID;
- your role (Superadmin/IT, Exam Moderator, Examiner or Invigilator), your
  directorate and your account status (active/inactive);
- a bcrypt hash of your password - never the password itself;
- security data: the number of consecutive failed sign-ins, any lockout time,
  whether you still have to replace a temporary password, and a session version
  used to sign out old sessions;
- your two-factor authentication data: an encrypted authenticator-app secret,
  when it was confirmed, and the last code time-step used to stop replay; and
- if you register a passkey, the credential ID, the **public** key, a label you
  give it (for example "Windows Hello"), an authenticator identifier (AAGUID),
  a signature counter and the last time it was used.

We never receive your fingerprint, face, iris or other biometric data. A
passkey's private key stays in your device or password manager. The server only
stores the public key it needs to verify a sign-in.

### 3.2 Candidates

Candidates are not staff accounts. When a moderator adds candidates from an
Excel or CSV list, the system stores:

- your name, email address and, when the list includes them, your phone number
  and ECG staff ID (for internal applicants);
- which quiz you were invited to, the person who imported the list, whether the
  access-code email was sent, when it was sent, and a plain-language error if it
  failed;
- a bcrypt hash of your access code - the code itself is not stored in the database;
- the number of wrong codes entered, any temporary block, the last sign-in time
  and a hash of the current browser session token (so signing in on a second
  computer signs the first one out).

### 3.3 Exam activity and results

While you sit a quiz, the system stores:

- when you started, your deadline, any extra time given, when you were last
  seen, when and how you submitted (yourself or because time ran out);
- every question version you were shown, the answer you chose, when you
  answered it, a save number used to ignore late/duplicate saves, and whether it
  was correct;
- your score, the maximum score, your percentage and whether you met the pass
  mark;
- if an invigilator added time, reopened your attempt or showed you a code, that
  action and who did it; and
- free-text notes an invigilator writes about the sitting (for example "PC froze
  at 10:15, moved to PC 12"). Candidates never see these notes.

### 3.4 Authoring and approval records

Questions, question versions, approvals and generated question sets record the
staff member who created, reviewed or approved them. That is staff-account data
(name and user ID), not candidate data. The IT console does not show question
content; examiners see their own questions and moderators see their
directorate's questions.

### 3.5 Technical and security data

The system records, on the server:

- IP address and browser user-agent for audit-log entries (sign-ins, failed
  sign-ins, account changes, exam-day actions) and for database/Redis sessions;
- the time of the action, the account or record involved, and old/new values for
  changes (which can include a name, email address, staff ID, quiz title or
  invigilator note);
- failed background jobs for 30 days; a failed access-code email job can contain
  the job data and a mail-server error that quotes an email address;
- application log entries; a failed code email logs the invitation ID and a
  masked mail-server error, which can include the recipient address in the
  server's own wording;
- rate-limit counters in cache, keyed by email/IP or a hash of a short-lived
  sign-in challenge token (kept for minutes); and
- the cached organisation tree (directorate/job-role/subject names, counts and
  moderator names), used to render the admin console.

### 3.6 Cookies and storage on your device

The application uses only cookies needed to deliver the service:

- `ecg_exam_session` - the signed-in session cookie (HTTP-only, `SameSite=Lax`,
  `Secure` in production);
- `XSRF-TOKEN` - the CSRF token Sanctum uses for stateful requests.

There are no advertising, analytics or third-party cookies. The React app also
uses browser `localStorage` for:

- `theme` - your light/dark preference; and
- `quiz-unsaved:<quiz start time>` - answers that have not yet reached the
  server, so a dropped connection does not lose them. Entries are removed once
  the answers save or the attempt is submitted.

### 3.7 What we do not collect

We do not ask for or intentionally collect:

- patient records, health data, or any special-category data;
- your national ID number, date of birth, gender, address, photograph, CV or
  qualifications through this system;
- biometric templates (passkeys keep them on your device);
- payment or bank details;
- social-media profiles or social-login data; or
- advertising identifiers, analytics events or cross-site tracking data.

Please do not put special-category or unnecessary personal data into free-text
fields such as invigilator notes or quiz instructions.

## 4. Why we use your data

We use personal data to:

1. **Create and secure staff accounts.** Authenticate you, enforce your role and
   directorate, require a second factor, lock accounts after repeated failures,
   and sign out sessions after a password or authenticator reset.
2. **Run recruitment tests.** Invite candidates, email access codes, check the
   code at sign-in, present the paper, save answers as they are chosen, enforce
   the time limit and mark the paper.
3. **Produce results and reports.** Show candidates their own result; give
   moderators and authorised staff candidate lists, attendance, results and
   session reports, including Excel exports.
4. **Keep the service secure and reliable.** Rate-limit abuse, detect wrong-code
   guessing, investigate failed sign-ins, audit exam-day actions, and recover
   from failed background jobs.
5. **Support you.** Respond to your questions, access requests or correction
   requests.
6. **Meet legal obligations and defend legal claims.** Keep records where the
   law requires, and establish, exercise or defend legal rights.

We do not use your data for marketing or profiling, and we do not make
recruitment decisions solely by automated means. The system calculates a score
against a pass mark set by the exam moderator; ECG staff make the recruitment
decision.

## 5. Our lawful basis

Where Ghana's Data Protection Act, 2012 (Act 843) applies, we rely on:

- **performance of a contract or steps before a contract** - running the
  recruitment test a candidate has been invited to, and managing a staff
  member's account;
- **legitimate interests** - assessing suitability for the role, protecting the
  system and its users, preventing fraud and abuse, and keeping audit records.
  We balance those interests against your rights; contact us if you want more
  information;
- **legal obligation** - where we must keep or disclose records; and
- **consent** - only where we specifically ask for it. You can withdraw consent
  at any time, without affecting processing that already happened.

If you are in a jurisdiction with additional rights (for example the EEA or the
UK), we will apply those rights where they apply. Nothing in this notice limits
a right you have under mandatory local law.

## 6. Who we share it with

### 6.1 People inside ECG

Access is role-based:

- **Superadmin (IT)** manages accounts and the organisation structure, and sees
  account activity. The role is designed not to see test questions.
- **Examiners** see the questions they wrote.
- **Exam Moderators** see questions, candidates, results and reports for their
  own directorate.
- **Invigilators** see the running test session and the candidates in it, and can
  add time, reopen an attempt, show a code or add a note.
- **Candidates** see their own quiz and result, not other candidates' data.

### 6.2 Service providers

The application code sends personal data to the following services. This is the
complete list of outbound integrations in the code; there is no analytics,
advertising, error-tracking or CDN integration.

| Service | What it receives | Why | When |
|---|---|---|---|
| **Mailgun** (Sinch Email) | Candidate name, email address, quiz title, job role, opening/closing times, duration, access code, quiz instructions and the sign-in link | Delivers the access-code email | When an authorised staff member sends or resends a code |
| **Have I Been Pwned** (Pwned Passwords API, delivered through Cloudflare) | The first five characters of the SHA-1 hash of a new password. No email address, name, account ID or IP address of the user is sent. HIBP cannot recover the password from the prefix. | Rejects passwords found in known breaches | When a staff password is set, if `PASSWORD_BREACH_CHECK` is enabled (the production default) |
| **ECG's hosting infrastructure** | All data stored by the application | Runs nginx/PHP-FPM, MySQL/MariaDB, Redis and the queue/scheduler | Always |
| **Your authenticator app** (for example Microsoft Authenticator, Google Authenticator or Authy) | The shared TOTP secret, shown as a QR code or setup key during enrolment | Generates your six-digit sign-in codes | When you enrol or reset two-factor authentication |
| **Your passkey provider** (for example Windows Hello, Apple iCloud Keychain, Google Password Manager, or a hardware security key) | A user handle and your email/display name during registration; the provider keeps the private key and any biometric data | Creates and unlocks your passkey | When you register or use a passkey |
| **Your email provider** | The access-code email and its contents | Delivers the email to your inbox | When a code is sent |

Notes on those providers:

- **Mailgun** is a Sinch company. Mailgun processes the message and delivery
  metadata on ECG's behalf under its data processing agreement, and may retain
  message logs according to its privacy policy
  (<https://www.mailgun.com/legal/privacy-policy>).
- **Have I Been Pwned** publishes its privacy policy at
  <https://haveibeenpwned.com/Privacy>. Its web servers keep access logs for up
  to 31 days. The request necessarily reveals ECG's server IP address to HIBP
  and Cloudflare, not the user's IP address. If the API is unreachable, the
  application lets the password through rather than blocking sign-in.
- **Hosting and backups:** this repository deploys to ECG's own server (nginx +
  PHP-FPM + MySQL/MariaDB + Redis) and does not configure a cloud host or backup
  service. If ECG deploys it with a cloud provider, backup provider or managed
  database, that provider is a processor and must be added to this table before
  go-live. [HOSTING/BACKUP PROVIDER TO CONFIRM]
- **Local development** uses Mailpit, a local test inbox. It never receives
  production data.
- The source code is hosted on GitHub, but GitHub does not receive production
  user data; only source code, tests and documentation are pushed there.

### 6.3 Other disclosures

We may disclose personal data:

- to professional advisers (legal, audit, insurance) under confidentiality;
- to a buyer or successor if ECG restructures, merges or transfers the service,
  subject to this notice;
- to a court, regulator or law-enforcement body where the law requires it, or
  where necessary to protect someone's safety or ECG's legal rights; and
- with your consent, to anyone else you ask us to share it with.

We do not sell personal data.

## 7. International transfers

Mailgun/Sinch and Have I Been Pwned/Cloudflare operate globally, so data may be
processed outside Ghana. Where that happens, we rely on the safeguards the
provider offers (for example its data processing agreement and standard
contractual clauses) and on any legal transfer mechanism required by applicable
law. Contact us for more information about the safeguard used for a particular
provider.

## 8. How long we keep it

The application applies the retention periods below. The periods are
configurable by ECG IT through the `PRIVACY_*` environment variables and are
enforced by the daily `php artisan privacy:prune` command. The values shown are
the defaults in `backend/config/privacy.php`.

| Data | Default period | What happens at the end |
|---|---|---|
| **Active staff account** | While you are authorised to use the system | Account stays until deactivated or deleted by IT |
| **Deleted staff account** | 90 days after deletion | Name, email, staff ID, password, remember token, authenticator secret, passkeys and API tokens are overwritten/deleted; the row stays (inactive) because quizzes, questions and audit entries reference it. Audit entries that recorded earlier changes keep their old values until the audit-log period ends |
| **Candidate identity and contact details** | 24 months after the quiz closes | Name becomes "Removed candidate", email becomes an `@privacy.invalid` marker, phone and staff ID are cleared; invitation notes are deleted; access-code and session-token hashes and mail errors are cleared |
| **Candidate answers, scores and attendance** | 24 months after the quiz closes | Kept in **de-identified** form (no name or contact details) for result statistics and audit purposes |
| **Audit logs** (including IP address, user agent, old/new values) | 12 months | Deleted |
| **Failed background jobs** | 30 days | Deleted |
| **Application logs** | 14 days when the recommended daily log channel is used [`LOG_STACK=daily`]; otherwise until ECG IT rotates the file | Rotated/deleted by the server operator |
| **Sessions** | 120 minutes of inactivity (configurable) | Expired by the framework; Redis/database session data is removed |
| **Rate-limit counters** | Minutes | Expire from cache |
| **Cached organisation tree** | 60 minutes, or immediately refreshed after a change | Directorate/job-role/subject names, counts and moderator names; expires from cache |
| **Mailgun message/delivery logs** | Per Mailgun's policy and ECG's DPA | Deleted by Mailgun under its policy |
| **Have I Been Pwned request logs** | Up to 31 days (per HIBP's policy) | Deleted by HIBP |
| **Backups** | [BACKUP RETENTION TO CONFIRM] | Deleted on ECG IT's rolling backup schedule; backups are not created by the application code |

A candidate is anonymised only once **every** quiz they were invited to closed
before the cutoff. A person removed from every quiz is anonymised 24 months
after their candidate record was last updated. The de-identified score record is
kept so historical reports and statistics do not break; it is no longer linked
to a name or contact details.

We may keep data longer where the law requires it, where a legal claim is
pending, or where it is needed for a security investigation. We do not keep it
longer than that purpose needs.

## 9. Your rights

Subject to applicable law, you can ask us to:

- **access** the personal data we hold about you and receive a copy;
- **correct** data that is wrong or incomplete;
- **delete** data we no longer need (we may anonymise it instead of deleting a
  result that must be kept for audit or statistics);
- **restrict** or **object to** processing based on legitimate interests;
- **port** data you provided to us, where the law gives that right;
- **withdraw consent** where we relied on consent; and
- **complain** to the Data Protection Commission of Ghana, or to your local
  supervisory authority.

To exercise a right, contact [PRIVACY CONTACT EMAIL] with enough information for
us to identify you (for candidates: the email address used for the quiz;
for staff: your work email and staff ID). We may ask for proof of identity to
avoid disclosing someone else's data. We will respond within the time required
by law. There is no fee for a normal request. If your record has already been
anonymised, we may no longer be able to identify it; we will tell you if that is
the case.

If you are a candidate, you can also ask the exam moderator or recruitment team
who invited you. If you are a staff member, you can ask ECG HR or IT. If you are
not satisfied with our response, you can complain to the Data Protection
Commission of Ghana.

## 10. Security

We use appropriate technical and organisational measures, including:

- HTTPS at the production edge and secure, HTTP-only, `SameSite=Lax` session
  cookies;
- CSRF protection on stateful requests and role-based access checks on every
  API route;
- bcrypt password hashing (cost 12 in production; lower only in tests), an
  encrypted authenticator secret, and hashed access codes and session tokens;
- a required second factor for staff (authenticator app or passkey), account
  lockout after repeated failures, per-account and per-IP rate limits, and
  session revocation after a password or authenticator reset;
- audit logging of sign-ins, failed sign-ins, account changes and exam-day
  actions, with client IP addresses trusted only from configured proxies;
- dependencies pinned in `backend/composer.lock` and
  `frontend/package-lock.json`, with CI installing from those lockfiles and
  running the test suites;
- least-privilege database and Redis access, with Redis and MySQL kept off the
  public candidate network in production; and
- no production data or secrets in source control.

No system is completely secure. If you think your data has been compromised,
contact [SECURITY CONTACT EMAIL] immediately. If a breach affects your personal
data, we will notify you and the Data Protection Commission as required by law.

## 11. Children

The system is for ECG staff and job applicants. It is not directed at children
under 18. If a candidate is under 18, please contact us before using the system
so we can handle the application appropriately.

## 12. Contact and publishing checklist

**Data controller:** ECG Training Centre

**Address:** [ECG TRAINING CENTRE ADDRESS]

**Privacy contact:** [PRIVACY CONTACT NAME], [PRIVACY CONTACT EMAIL],
[PRIVACY CONTACT PHONE]

**Security contact:** [SECURITY CONTACT EMAIL]

Before this notice is published, ECG must:

- [ ] Replace every `[BRACKETED PLACEHOLDER]`.
- [ ] Confirm the legal entity name, address and contact details.
- [ ] Confirm the hosting provider (if not ECG's own server) and the backup
      provider and retention period; add them to section 6.2 and section 8.
- [ ] Confirm Mailgun is the production email provider; if another SMTP provider
      is used, replace the Mailgun row with that provider's name and policy.
- [ ] Confirm whether `PASSWORD_BREACH_CHECK` is enabled in production. If it is
      disabled, remove the Have I Been Pwned row and the related text.
- [ ] Confirm the retention periods in `backend/config/privacy.php` and
      `backend/.env.example` match the notice.
- [ ] Confirm that `privacy:prune` is scheduled on the production host (the
      scheduler container or cron running `php artisan schedule:run`).
- [ ] Have the notice reviewed by ECG's legal/data-protection adviser.
- [ ] Add a link to this notice on the sign-in screen and in the staff console.

## 13. Changes to this notice

We may update this notice when the system or the law changes. The "Last updated"
date at the top will change, and material changes will be communicated to staff
and, where we have their contact details, to affected candidates. The current
version is always the one published with the system.

## Appendix A - Where the data lives in the code

This appendix is for ECG IT and anyone reviewing this notice against the code.
It is not part of the user-facing summary.

| Data | Storage | Notes |
|---|---|---|
| Staff account, password hash, role, directorate, lockout, 2FA, passkey public key | `users`, `webauthn_credentials` | `User` model; password hashed; `two_factor_secret` encrypted with `APP_KEY`; passkeys store only the public key |
| Candidate identity and contact details | `candidates` | Name, email (unique), optional phone and staff ID |
| Invitation and access-code state | `quiz_invitations` | Bcrypt hash of code; email status/error; wrong-code count/block; session-token hash |
| Answers, scores and timing | `quiz_attempts`, `attempt_questions` | One attempt per invitation; answer saved per question |
| Invigilator notes | `quiz_invitation_notes` | Free text about one candidate; deleted on anonymisation |
| Audit trail | `audit_logs` | IP address, user agent, old/new JSON values; deleted after 12 months |
| Sessions | `sessions` table or Redis | IP, user agent, payload; 120-minute idle lifetime |
| Rate limits | Cache (Redis/file/database) | Short-lived counters keyed by email/IP or challenge hash |
| Cached organisation tree | Cache (Redis/file/database) | Directorate/job-role/subject names, counts and moderator names; 60-minute TTL |
| Application logs | `backend/storage/logs/laravel.log` (or the configured channel) | Mail failures log invitation ID and masked SMTP error |
| Failed queue jobs | `failed_jobs` table | May contain a job payload and an SMTP error with an email address |
| Personal access tokens | `personal_access_tokens` | Only for non-stateful API clients; the SPA uses the session cookie |
| Local browser data | `localStorage` | `theme`; `quiz-unsaved:<opens_at>` pending answers |

## Appendix B - Outbound calls in the code

| Code | Outbound destination | Data |
|---|---|---|
| `backend/app/Jobs/SendQuizAccessCode.php` -> `Mail::to(...)->send(new QuizAccessCodeMail(...))` | The SMTP server configured in `MAIL_*` (Mailgun in the current shape) | Candidate name and email, quiz title, job role, dates, duration, access code, instructions, sign-in link |
| `backend/app/Providers/AppServiceProvider.php` -> `Password::defaults(...)->uncompromised()` | `api.pwnedpasswords.com/range/<first 5 SHA-1 chars>` (Have I Been Pwned) | First five characters of the SHA-1 hash of a new password only |
| `backend/app/Services/TwoFactorService.php` | The user's authenticator app (via the QR code / setup key shown in the browser) | TOTP secret |
| `backend/app/Services/PasskeyService.php` | The user's browser/authenticator | User handle, email and display name during registration; no biometric data leaves the device |
| `frontend/src/pages/candidate/CandidateQuizPage.tsx` | Browser `localStorage` only | Unsaved answers, keyed by quiz start time |
| `backend/app/Services/PersonalDataPruner.php` + `backend/routes/console.php` | No outbound call; database/cache only | Applies the retention table in section 8 |

There are no other `Http::`, Guzzle, `curl`, analytics, font-CDN, image-CDN or
error-reporting calls in the application code. Fonts are self-hosted through
`@fontsource/poppins`; UI components are bundled from `@ui5/webcomponents`; the
QR code is generated locally as an SVG data URI.

## Appendix C - Why this notice says what it says

- **No patient data:** the application models staff, candidates, questions,
  quizzes, attempts and answers. There is no patient, health-record or
  clinical-data field in the migrations.
- **No sale of data:** there is no billing, advertising or data-sharing
  integration in the code.
- **Mailgun:** the access-code job uses Laravel's mailer, the mail views contain
  the candidate's name/email and code, and the codebase's tests and Docker
  comments identify Mailgun as the configured SMTP provider.
- **Have I Been Pwned:** `Password::defaults()` adds `uncompromised()` when
  `auth.password_breach_check` is true; the tests show the range-API call and
  the five-character prefix.
- **Retention:** `backend/config/privacy.php`, `PersonalDataPruner` and the
  daily `privacy:prune` schedule in `backend/routes/console.php` implement the
  periods. A value of `0` disables a category, so if ECG changes a period, this
  notice must change with it.

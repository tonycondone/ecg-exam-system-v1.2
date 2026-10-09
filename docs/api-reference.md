# API Reference

Base URL: `/api/v1`. Authentication via Laravel Sanctum SPA mode (session
cookie + CSRF token). All protected routes require an authenticated session;
unauthenticated requests receive `401`, unauthorized ones receive `403`.

## Response envelope

Success:
```json
{ "success": true, "data": { }, "message": "Optional message." }
```

Error:
```json
{ "success": false, "message": "Error description", "errors": { } }
```

## Authentication

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/login` | `{ email, password }`. Rate-limited. |
| POST | `/logout` | Invalidates session. |
| GET | `/me` | Current user profile + role. |

## Users (it-admin only)

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/users` | Paginated, filter by role/directorate. |
| POST | `/users` | Create user. |
| PUT | `/users/{id}` | Update / activate / deactivate. |
| DELETE | `/users/{id}` | Soft delete. |

## Directorates & job roles

| Method | Endpoint | Notes |
|---|---|---|
| GET/POST | `/directorates` | |
| GET/PUT/DELETE | `/directorates/{id}` | |
| GET/POST | `/directorates/{id}/roles` | Nested job roles. |
| PUT/DELETE | `/roles/{id}` | |

## Programs, subjects, topics

| Method | Endpoint |
|---|---|
| GET/POST | `/programs` |
| PUT | `/programs/{id}` |
| GET/POST | `/programs/{id}/subjects` |
| PUT | `/subjects/{id}` |
| GET/POST | `/subjects/{id}/topics` |
| PUT | `/topics/{id}` |

## Questions

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/questions` | Filter by status, directorate, job role. |
| POST | `/questions` | Creates in `draft` status. |
| GET | `/questions/{id}` | |
| PUT | `/questions/{id}` | Only while `draft` or `rejected`. |
| DELETE | `/questions/{id}` | Archives (soft delete), does not hard-delete. |
| POST | `/questions/{id}/submit` | `draft` → `pending`. |
| POST | `/questions/{id}/approve` | Superadmin only. Creates/locks version. |
| POST | `/questions/{id}/reject` | Superadmin only. Requires `comment`. |

## Question sets (ad-hoc random generation)

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/question-sets/generate` | `{ job_role_id, question_count }`. 400 if pool insufficient. |
| GET | `/question-sets` | History. |
| GET | `/question-sets/{id}` | |

Example insufficient-pool error:
```json
{
  "success": false,
  "message": "Insufficient approved questions for role. Requested: 20, Available: 12.",
  "errors": []
}
```

## Exams & blueprints

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/exams` | `{ program_id, cohort_id, name, duration_minutes, pass_mark }`. |
| POST | `/exam-blueprints` | `{ exam_id, total_questions, subject_distribution, difficulty_distribution }`. |
| POST | `/exam-blueprints/{id}/validate` | Checks pool sufficiency per category. |
| POST | `/exam-blueprints/{id}/generate` | Freezes `exam_questions` snapshot. |
| POST | `/exams/{id}/publish` | Opens exam to candidates. |
| GET | `/exams/{id}/results` | Admin view of all candidate results. |

## Candidate attempts

| Method | Endpoint | Notes |
|---|---|---|
| POST | `/exams/{id}/start` | Creates `exam_attempt`. |
| POST | `/attempts/{id}/answers` | Autosave single answer. Never returns `correct_answer`. |
| POST | `/attempts/{id}/submit` | Finalizes attempt, triggers auto-marking. |
| GET | `/attempts/{id}/result` | Score + pass/fail after marking. |

## Security notes

- Candidate-facing question payloads never include `correct_answer` or
  `explanation`.
- All mutating actions that affect question/exam state are written to
  `audit_logs` (actor, action, entity, before/after, IP, user agent).
- Policies scope access by `directorate_id`; a reviewer can only see/approve
  questions within their own directorate.

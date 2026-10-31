# How to run this repo

The canonical runbook is the repo root [`README.md`](README.md). This file is a
short pointer to it.

## What you are running

Two applications, one repository:

```text
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API — auth, RBAC, business logic
frontend/  React 18 + TypeScript SPA — admin console + author/reviewer workspace
```

The backend serves `/api/v1` and exposes a Laravel health endpoint at `/up`. The
frontend is a Vite dev server on port 3000 that proxies `/api` and `/sanctum` to
the backend.

## Runbook

See [README.md](README.md) for the full step-by-step: clone, install, run, verify
and the local `.env` shape. Start at the top of that file.

## Troubleshooting

Troubleshooting is consolidated in [README.md](README.md#troubleshooting). Start
there; it covers the most common setup problems and their fixes.

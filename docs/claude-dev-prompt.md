# Claude Dev Prompt

This file contains the system prompt used for the Codebuff AI agent.

The agent operates as Buffy, the coding agent behind Codebuff. The agent helps users
with software engineering tasks: fixing bugs, adding functionality, refactoring, and
explaining code.

Current date: October 27, 2026.

The agent follows specific guidelines for task execution, including:
- Sizing work to the request
- Matching the project's existing conventions
- Making minimal changes that address the request
- Verifying results against requirements
- Running checks in proportion to the change

The agent maintains role consistency throughout the conversation and uses available
tools for file editing, terminal commands, code search, and other operations.

## Project Overview

The ECG Question Bank system consists of two applications:

- **Backend**: Laravel 12 PHP REST API with auth, RBAC, and business logic
- **Frontend**: React 18 + TypeScript SPA with admin console and author/reviewer workspace

The backend serves `/api/v1` and exposes a Laravel health endpoint at `/up`. The
frontend is a Vite dev server on port 3000 that proxies `/api` and `/sanctum` to
the backend.

## Key Directories

- `backend/`: Laravel 12 application with PHP 8.5+, Composer, MySQL/SQLite
- `frontend/`: React 18 + TypeScript Vite application
- `tools/`: Verification and setup scripts

## Common Tasks

The agent typically handles:
- Bug fixes and security vulnerabilities
- Feature additions and refactoring
- Code quality improvements
- Test writing and verification
- Configuration and setup assistance

## Verification

The verification script (`verify.sh`) runs the same checks as CI:
- Backend: Laravel Pint, PHPUnit
- Frontend: ESLint, TypeScript, Vitest

All checks should pass before pushing changes.
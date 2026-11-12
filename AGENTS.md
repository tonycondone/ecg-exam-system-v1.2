# AGENTS.md

Guidance for coding agents in this repository. Setup, run and troubleshooting live in
[README.md](README.md); this file covers where things are, how code here is written, and what has to
pass before you call it done.

## Two applications, one repository

| Path | What it is |
| --- | --- |
| `backend/` | Laravel 12 / PHP 8.5 REST API under `/api/v1`. Sanctum cookie sessions, RBAC, business logic. |
| `frontend/` | React 19 + TypeScript SPA built by Vite. Admin console, author/reviewer workspace, candidate exams. |
| `tools/` | `verify.ps1` (all checks), load-test scripts. |
| `docs/`, `deploy/` | API overview, production runbook. |

The frontend dev server is port 3000 (strict), proxying `/api` and `/sanctum` to the backend on
`http://127.0.0.1:8000`.

## Skills

### SakaniUI — `.agents/skills/sakaniui/SKILL.md`

Load it with the `skill` tool under the name `sakaniui` before answering anything about SakaniUI,
`@sakaniui/react`, its MCP server, its icons or its emoji.

The `sakaniui` MCP server is configured for this project in two files, because the clients disagree on
format: `.mcp.json` (top-level `mcpServers`) and `.vscode/mcp.json` (top-level `servers` plus
`"type": "stdio"`). Both use the Windows launch form `cmd /c npx -y @sakaniui/mcp` — `npx` is a
`.cmd` shim, so it has to go through `cmd`. It ships its own bundled reference data, so its lookup
tools answer without the package being installed. The server cannot read our `node_modules`, so pass
`installedVersion: "0.15.0"` explicitly when a tool asks for one.

**It is a reference and a single trial screen, not the stack.** `@sakaniui/react` 0.15.0 is a
dependency only so `frontend/src/pages/SakaniTrialPage.tsx` could be built; that page is the sole
consumer, reached at `/design-trial` via a `React.lazy` route in `frontend/src/routes/AppRoutes.tsx`.
The lazy boundary matters: the page imports `@sakaniui/react/tokens.css` and `style.css`, and keeping
those in a lazy chunk stops SakaniUI's tokens and global rules from reaching the rest of the app.
`frontend/src/pages/sakaniui-trial.css` then re-asserts Poppins on `body` (SakaniUI's tokens set the
document font) and maps its accent/surface tokens onto the ECG palette, with a `.dark` block matched
to the app's `data-theme`.
Every other screen stays on `frontend/src/components/` with Tailwind and the ECG tokens. Adding
SakaniUI to another screen, or mixing both systems in one view, is a decision to put to the user —
migrate one screen at a time.

The same rule applies to its icons and emoji. This project's icons are its own inline SVG set:
`<Icon name="users" />` from `frontend/src/components/Icon.tsx`, typed by `IconName`. Nothing here
imports UI5's icon collection, so an icon that isn't in that file has to be added there — a SakaniUI
or Tabler icon name will not resolve.

## Checks

Run these before finishing any frontend change; all four must be green.

```bash
cd frontend
npm run lint        # ESLint, --max-warnings 0: a warning fails the build
npx tsc -b          # type-check only
npm run test        # Vitest, run once
npm run build       # tsc -b && vite build
```

Backend changes:

```bash
cd backend
./vendor/bin/pint --test
php artisan test
```

`verify.sh` at the repo root and `tools/verify.ps1` run both sides plus the production build. Note
that `verify.sh` **starts both dev servers and blocks** once every check passes — don't leave it
running in an automated session.

## Frontend conventions

### Layout

`src/pages/` holds route-level screens, `src/features/<domain>/` holds a domain's components and
TanStack Query hooks (`useUsers.ts`, `useQuestions.ts`), `src/components/` holds the shared UI kit,
`src/api/` holds HTTP modules, `src/hooks/` holds cross-cutting hooks, `src/types/` holds shared
types (barrel at `index.ts`).

Import with the `@/` alias for `src` (`@/components/Button`), never `../../..` chains. Routing is
`src/routes/AppRoutes.tsx` with `ProtectedRoute` for authenticated areas.

### Components and styling

- Named function components (`export function Thing({ … }: ThingProps)`), props interface declared
  next to the component and exported only when callers need it. Existing components are plain
  functions — no `React.FC`, no `forwardRef`, no `defaultProps`.
- Before writing markup for a button, modal, table, form field, badge, spinner, pager or page header,
  use the existing one from `src/components/` (`Button`, `Modal`, `Table`, `FormField`, `Badge`,
  `Spinner`, `Pager`, `PageHeader`, `ListDropdown`, `RowMenu`, `CodeInput`, `AuthCard`).
- Class strings shared across pages live in `src/utils/ui.ts` (`inputClassName`, `pageTitleClassName`)
  rather than being retyped.
- Tailwind 4. Theme tokens are declared in `@theme` in `src/index.css` (`brand-50/100/500/600/700`,
  Poppins) and the console tokens in `src/ecg-theme.css`. Use them instead of new hex values, and
  don't add a CSS-in-JS dependency.
- Icons: `<Icon name="…" />` from `src/components/Icon.tsx` (20×20, 1.6 stroke, `currentColor`,
  `name` typed as `IconName`). New glyphs are added to the `paths` map there; decorative icons are
  paired with visible text or an `aria-label`.
- Typography: Poppins, bundled locally from `@fontsource/poppins` because the CSP allows fonts from
  `'self'` only.

### Forms

`react-hook-form` + `zod` via `zodResolver`, one schema per form declared above the component. Every
field renders through `FormField` (`label` + `htmlFor` + `error`), and every `setError` target needs
a visible `FormField error` sink — the project has been burned by 422 field errors that rendered
nowhere, and there are tests asserting each one. Password rules come from
`src/utils/passwordPolicy.ts` (`strongPassword`, `PASSWORD_POLICY_HINT`).

### Data

- HTTP goes through `src/api/client.ts` (`apiClient`), which is preconfigured for Sanctum
  (`withCredentials`, `withXSRFToken`) and normalises failures to `ApiError` with `status`,
  `errors` (field → messages) and `code`. Don't call `axios` directly in a component.
- Server state is TanStack Query. Add hooks in `src/features/<domain>/use*.ts`, reuse the shared
  `queryClient`, and invalidate the affected keys after a mutation rather than refetching by hand.
- Pagination/filtering state that must survive a reload goes in the URL via `useSearchParams`
  (see `usePagination`).

### Permissions

Gate UI with `usePermissions()` (`canManageUsers`, `canManageQuestions`, `canViewQuizzes`, …), never
by comparing `user.role` to string literals in a page. The helpers mirror `backend/app/Policies/`, so
a policy change means changing both, and the backend remains the authority.

### UI5 / SAPUI5

`@ui5/webcomponents-react` is limited to two places: `ThemeProvider` in `src/main.tsx` and `Dialog`
inside `src/components/Modal.tsx`. Keep it that way — wrap any new UI5 control in a component under
`src/components/` so callers depend on our props, not SAPUI5's.

### Security constraints (CSP)

The dev server, preview server and production nginx send a strict Content-Security-Policy. It allows
fonts only from `'self'` and images only from `'self'` and `data:` — so no CDN fonts, no remote
images, no new inline `<script>` (the policy allow-lists one by hash). Adding anything external means
changing the policy in
`frontend/vite.config.ts`, `frontend/vite.config.js`, `deploy/nginx/ecg-exam-security-headers.conf`
and `docker/production/security-headers.conf` — the same string is duplicated in all four.

`vite.config.js` is a compiled copy of `vite.config.ts`, and it is the one Vite actually loads (it
takes precedence over the `.ts`). A change made only to `vite.config.ts` has no effect — edit both.

### Tests

Vitest with Testing Library and jsdom, `globals: true`, setup in `src/test-setup.ts`. Tests sit in
`__tests__/` beside the code they cover (`src/components/__tests__/`, `src/features/*/__tests__/`).
Prefer asserting on what a user sees (`screen.getByRole('button', { name: … })`) over implementation
details, and cover the failure path (422 field errors, permission denials, empty states) rather than
only the happy one.

### Tooling

- TypeScript is `strict` with `noUnusedLocals` and `noUnusedParameters`; unused imports fail `tsc -b`.
- ESLint config is `.eslintrc.cjs`; unused args are allowed only when prefixed `_`.
- Prettier: single quotes, semicolons, trailing commas, 100 columns.

## Backend touchpoints

Work in `backend/` follows Laravel conventions: controllers stay thin, authorization lives in
policies, validation in Form Requests, and API shapes are covered by the feature suite in
`backend/tests/Feature`. If you add or change a route, update `docs/api-reference.md` (it is an
overview, not a generated spec — `php artisan route:list --path=api/v1` is the full list). Database
migrations that use MySQL-only SQL must branch on the driver name, because tests run on SQLite.

## Before you finish

- [ ] `npm run lint`, `npx tsc -b`, `npm run test`, `npm run build` all pass (frontend change).
- [ ] `./vendor/bin/pint --test` and `php artisan test` pass (backend change).
- [ ] New UI reuses `src/components/` and Tailwind tokens instead of hand-rolled markup and hex values.
- [ ] New permission checks go through `usePermissions()` and match the backend policy.
- [ ] No new external resource without the matching CSP change in all four files listed above.
- [ ] Nothing imports `@sakaniui/react`, its icons or its emoji into this app.

# Third-party notices and license scope

This repository's source code is licensed under the MIT License in
[LICENSE](LICENSE). That license does **not** cover the ECG name or logo, the
screenshots and PDF derived from ECG material, or the question content supplied
by ECG. Those remain the property of their owners and are included here for the
ECG Training Centre deployment only. Replace them or obtain permission before
redistributing this repository or a built copy of it.

## Runtime dependencies

The exact versions are pinned in `backend/composer.lock` and
`frontend/package-lock.json`. The full license text for each package ships in
its own package directory (`backend/vendor/<vendor>/<package>/LICENSE` and
`frontend/node_modules/<package>/LICENSE`).

### Backend (PHP)

| Package | License |
|---|---|
| `laravel/framework`, `laravel/sanctum`, `laravel/tinker` | MIT |
| `bacon/bacon-qr-code` | BSD-2-Clause |
| `lbuchs/webauthn` | MIT |
| `pragmarx/google2fa` | MIT |
| Transitive Symfony, Guzzle, Monolog and Illuminate packages | MIT (a few Symfony polyfills are MIT or BSD-3-Clause) |

### Frontend (JavaScript/TypeScript)

| Package | License |
|---|---|
| `react`, `react-dom`, `react-router-dom` | MIT |
| `@tanstack/react-query`, `axios`, `react-hook-form`, `zod` | MIT |
| `@hookform/resolvers` | MIT |
| `@ui5/webcomponents`, `@ui5/webcomponents-base`, `@ui5/webcomponents-fiori`, `@ui5/webcomponents-icons`, `@ui5/webcomponents-react` | Apache-2.0 |
| `@fontsource/poppins` | SIL Open Font License 1.1 (OFL-1.1) |

Apache-2.0 and OFL-1.1 require their notices and license text to travel with
the distributed files. The packages include those files; if you publish a
minified bundle, keep the license comments or ship the package license texts
alongside it.

## Build and test dependencies (not shipped to users)

| Package | License |
|---|---|
| `vite`, `vitest`, `eslint`, `prettier`, `postcss`, `tailwindcss`, `jsdom` | MIT |
| `typescript`, `@playwright/test` | Apache-2.0 |
| `phpunit/phpunit`, `mockery/mockery` | BSD-3-Clause |
| `laravel/pint`, `fakerphp/faker`, `nunomaduro/collision`, `spatie/laravel-ignition` | MIT |

## Assets

- `frontend/src/assets/ecg-logo.png` and the favicons in `frontend/public/` are
  ECG branding, not MIT-licensed source code.
- `frontend/public/login-art.svg` is part of the application's UI artwork.
- The images in `docs/images/` are screenshots and derived material from the ECG
  roles and sign-in guide.
- Question text and sample question packs under `backend/examples/` are content,
  not code, and are not licensed for reuse outside this deployment.

If you fork this repository for another organisation, replace the ECG branding
and content, or confirm in writing that you may use them.

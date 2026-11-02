# API Reference

## Backend API

The backend serves REST API endpoints under `/api/v1`. All responses use JSON format.

### Health Check

`GET /up`

Returns `200` when the application is running. Useful for load balancer health checks.

### Authentication

All auth-related endpoints are under `/sanctum`.

### Full route list

Run `php artisan route:list --path=api/v1` in the backend for the authoritative,
current list of every endpoint, its method, middleware and signature. The routes
live in `backend/routes/api.php` and are grouped under the `api/v1` prefix with
the `auth:sanctum` middleware where noted.

The candidate quiz flow lives under `/api/v1/candidate/*` and is the hot path:
sign-in once, then a clock poll every 30 s and an answer save per question as the
candidate clicks.

## Frontend Integration

The frontend proxies `/api` and `/sanctum` to the backend at `127.0.0.1:8000`
via the Vite dev server. This keeps the browser same-origin for Sanctum cookies.

### CORS

`CORS_ALLOWED_ORIGINS` controls allowed origins. The default local setup includes
`http://localhost:3000` for local development.

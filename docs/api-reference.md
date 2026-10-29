# API Reference

## Backend API

The backend serves REST API endpoints under `/api/v1`. All responses use JSON format.

### Health Check

`GET /up`

Returns `200` when the application is running. Useful for load balancer health checks.

### Authentication

All auth-related endpoints are under `/sanctum`.

### API Routes

| Method | Endpoint | Description |
| --- | --- | --- |
| GET | `/api/v1/...` | Various API resources |

## Frontend Integration

The frontend proxies `/api` and `/sanctum` to the backend at `127.0.0.1:8000`
via the Vite dev server. This keeps the browser same-origin for Sanctum cookies.

### CORS

`CORS_ALLOWED_ORIGINS` controls allowed origins. The default local setup includes
`http://localhost:3000` for local development.

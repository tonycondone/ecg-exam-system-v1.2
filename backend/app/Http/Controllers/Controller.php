<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class Controller
{
    use AuthorizesRequests;
    use ValidatesRequests;

    /**
     * Standard success envelope: {"success": true, "data": ..., "message": "..."}.
     *
     * When the payload is a paginator (a raw Eloquent paginator or a resource
     * collection wrapping one), the envelope additionally carries `meta` and
     * `links` so paginated consumers get everything in one response:
     *
     * {"success": true, "data": [...], "meta": {...}, "links": {...}, "message": ""}
     */
    protected function success(mixed $data = null, string $message = '', int $status = 200): JsonResponse
    {
        $payload = [
            'success' => true,
            'data' => $data,
        ];

        $paginator = $data instanceof LengthAwarePaginator
            ? $data
            : ($data instanceof JsonResource && $data->resource instanceof LengthAwarePaginator
                ? $data->resource
                : null);

        if ($paginator !== null) {
            $payload['meta'] = [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ];

            $payload['links'] = [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];
        }

        $payload['message'] = $message;

        return response()->json($payload, $status);
    }

    /**
     * Standard error envelope: {"success": false, "message": "...", "errors": {...}}.
     */
    protected function error(string $message, array $errors = [], int $status = 422): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }
}

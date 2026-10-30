<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditDescriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * IT admin views of the audit log: account activity and sign-in history.
 */
class LogController extends Controller
{
    public function activity(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->whereIn('entity_type', AuditDescriber::ACCOUNT_ENTITIES)
            ->whereNotIn('action', [...AuditDescriber::SIGN_IN_ACTIONS, ...AuditDescriber::CANDIDATE_SESSION_ACTIONS, 'auth.logout'])
            ->latest('created_at')->latest('id');

        if ($search = trim((string) $request->query('search'))) {
            $people = User::withTrashed()->where('name', 'like', "%{$search}%")->pluck('id');
            $query->where(fn ($q) => $q
                ->where(fn ($s) => $s->where('entity_type', 'user')->whereIn('entity_id', $people))
                ->orWhereIn('user_id', $people));
        }

        return $this->page($query->paginate($this->perPage($request)), fn ($items) => AuditDescriber::activity($items));
    }

    public function signIns(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->whereIn('action', AuditDescriber::SIGN_IN_ACTIONS)
            ->when($request->query('result') === 'failed', fn ($q) => $q->where('action', 'auth.login.failed'))
            ->latest('created_at')->latest('id');

        return $this->page($query->paginate($this->perPage($request)), fn ($items) => AuditDescriber::signIns($items));
    }

    private function page(LengthAwarePaginator $page, callable $present): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $present(collect($page->items()))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'message' => '',
        ]);
    }
}

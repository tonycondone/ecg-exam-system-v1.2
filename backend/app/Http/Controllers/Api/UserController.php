<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('directorate')
            // Filters mirrored by the SPA's user management screen
            // (frontend ListUsersParams): role, directorate, search.
            ->when(
                $request->query('role'),
                fn ($query, $role) => $query->where('role', $role),
            )
            ->when(
                $request->query('directorate_id'),
                fn ($query, $directorateId) => $query->where('directorate_id', $directorateId),
            )
            ->when(
                $request->query('search'),
                function ($query, $search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                },
            )
            ->paginate($request->integer('per_page', 15));

        return $this->success(UserResource::collection($users));
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return $this->success(new UserResource($user->load('directorate')));
    }

    /**
     * Only it-admin may create users (enforced in StoreUserRequest via
     * UserPolicy::create). Password is hashed automatically by the
     * `password` => 'hashed' cast on the User model.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        AuditLogService::log($request->user(), 'user.created', $user, null, $user->toArray());

        return $this->success(new UserResource($user), 'User created.', 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        // UserPolicy::update() deliberately allows every authenticated user
        // to edit their *own* record (name/email/password). Role, directorate
        // and status are privileged fields - without the gate below, any
        // candidate could PATCH /users/{self} with {"role":"it-admin"} and
        // escalate to a privileged account, so they are prohibited unless the
        // actor is an it-admin (README RBAC: only IT admins manage accounts).
        $mayEditPrivilegedFields = $request->user()->role === UserRole::ItAdmin;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'unique:users,email,' . $user->id],
            'password' => ['sometimes', 'string', 'min:8'],
            'role' => $mayEditPrivilegedFields
                ? ['sometimes', 'in:it-admin,admin,superadmin,candidate']
                : ['prohibited'],
            'directorate_id' => $mayEditPrivilegedFields
                ? ['sometimes', 'nullable', 'exists:directorates,id']
                : ['prohibited'],
            'status' => $mayEditPrivilegedFields
                ? ['sometimes', 'in:active,inactive']
                : ['prohibited'],
        ]);

        $old = $user->toArray();
        $user->update($data);

        AuditLogService::log($request->user(), 'user.updated', $user, $old, $user->toArray());

        return $this->success(new UserResource($user), 'User updated.');
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $old = $user->toArray();
        $user->delete();

        AuditLogService::log($request->user(), 'user.deleted', $user, $old, null);

        return $this->success(null, 'User deleted.');
    }
}

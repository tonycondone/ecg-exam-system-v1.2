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
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('directorate')
            ->withLastLogin()
            // Filters mirrored by the SPA's user management screen
            // (frontend ListUsersParams): role, status, directorate, search.
            ->when(
                $request->query('role'),
                fn ($query, $role) => $query->where('role', $role),
            )
            ->when(
                $request->query('status'),
                fn ($query, $status) => $query->withAccountStatus($status),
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
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('staff_id', 'like', "%{$search}%");
                    });
                },
            )
            ->orderBy('name')
            ->paginate($this->perPage($request));

        // Per-role totals for the role tabs (independent of the filters).
        $response = $this->success(UserResource::collection($users));
        $payload = $response->getData(true);
        $payload['counts'] = User::query()
            ->toBase() // plain strings as keys (the model casts role to an enum)
            ->selectRaw('role, count(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role')
            ->map(fn ($total) => (int) $total);

        return $response->setData($payload);
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return $this->success(new UserResource($user->load('directorate')));
    }

    /**
     * Only superadmin may create users (enforced in StoreUserRequest via UserPolicy::create). Password is hashed automatically by the `password` => 'hashed' cast on the User model.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        // The admin chose this password, so the user must replace it with one only they know on first login.
        $user->forceFill(['must_change_password' => true])->save();

        AuditLogService::log($request->user(), 'user.created', $user, null, $user->toArrayWithDefaults());

        return $this->success(new UserResource($user), 'User created.', 201);
    }

    /**
     * Update user record. Only superadmin (IT) may edit privileged fields (role, directorate, status, staff_id). Non-superadmins may edit only their own name/email via the self-service path.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        // Only superadmin (IT) may edit privileged fields.
        // Non-superadmins are prohibited from changing role, directorate, status, or staff_id.
        $isSuperadmin = $request->user()->role === UserRole::Superadmin;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'unique:users,email,' . $user->id],
            // Passwords never change through a generic update: it-admins use POST /users/{user}/reset-password and users replace that via POST /me/password.
            'password' => ['prohibited'],
            // Role/directorate/status/staff_id are privileged fields - only superadmin may change them.
            'role' => $isSuperadmin
                ? ['sometimes', Rule::in(UserRole::assignableInConsole()), function ($attribute, $value, $fail) use ($request, $user) {
                    if ($request->user()->is($user) && $value !== $user->role->value) {
                        $fail('You cannot change your own role. Ask another Superadmin (IT).');
                    }
                }]
                : ['prohibited'],
            'directorate_id' => $isSuperadmin
                ? ['sometimes', 'nullable', 'exists:directorates,id']
                : ['prohibited'],
            'status' => $isSuperadmin
                ? ['sometimes', 'in:active,inactive']
                : ['prohibited'],
            'staff_id' => $isSuperadmin
                ? ['sometimes', 'nullable', 'string', 'max:50', 'unique:users,staff_id,' . $user->id]
                : ['prohibited'],
        ]);

        // Build the effective role/directate after validation, but only superadmin can set them.
        $role = UserRole::from($data['role'] ?? $user->role->value);
        $directorate = array_key_exists('directorate_id', $data) ? $data['directorate_id'] : $user->directorate_id;

        // Superadmin must have directorate_id = null; non-superadmin must have a directorate.
        if ($role === UserRole::Superadmin) {
            $data['directorate_id'] = null;
        } elseif ($directorate === null) {
            return $this->error('The given data was invalid.', [
                'directorate_id' => ['Choose the directorate they work in.'],
            ], 422);
        }

        $old = $user->toArrayWithDefaults();
        $user->update($data);

        AuditLogService::log($request->user(), 'user.updated', $user, $old, $user->toArrayWithDefaults());

        return $this->success(new UserResource($user->load('directorate')), 'User updated.');
    }

    /**
     * Lift a login lockout (see AuthController::login) and reset the consecutive failed-attempt count.
     */
    public function unlock(Request $request, User $user): JsonResponse
    {
        $this->authorize('unlock', $user);

        $old = ['failed_login_attempts' => $user->failed_login_attempts, 'locked_at' => $user->locked_at];
        $user->clearFailedLogins();

        AuditLogService::log($request->user(), 'user.unlocked', $user, $old, [
            'failed_login_attempts' => 0,
            'locked_at' => null,
        ]);

        return $this->success(new UserResource($user), 'User unlocked.');
    }

    /**
     * Password recovery: an it-admin issues a temporary password. This also clears any lockout, ends all existing sessions/tokens, and forces the user to choose their own password at next login.
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->authorize('resetPassword', $user);

        $data = $request->validate([
            'password' => ['required', 'string', Password::defaults()],
        ]);

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => true,
            'failed_login_attempts' => 0,
            'locked_at' => null,
        ])->save();

        $user->revokeAllAccess();

        // Never log the password itself.
        AuditLogService::log($request->user(), 'user.password_reset', $user);

        return $this->success(new UserResource($user), 'Temporary password set.');
    }

    /**
     * Lost or replaced phone: remove the user's authenticator enrolment so they set it up again at next login. Ends all their sessions/tokens.
     */
    public function resetTwoFactor(Request $request, User $user): JsonResponse
    {
        $this->authorize('resetTwoFactor', $user);

        $user->resetTwoFactor();

        AuditLogService::log($request->user(), 'user.two_factor_reset', $user);

        return $this->success(new UserResource($user), 'Two-factor authentication reset.');
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $old = $user->toArrayWithDefaults();
        $user->delete();

        AuditLogService::log($request->user(), 'user.deleted', $user, $old, null);

        return $this->success(null, 'User deleted.');
    }
}

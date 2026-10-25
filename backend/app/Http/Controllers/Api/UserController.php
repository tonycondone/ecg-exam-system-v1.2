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
     * Only it-admin may create users (enforced in StoreUserRequest via
     * UserPolicy::create). Password is hashed automatically by the
     * `password` => 'hashed' cast on the User model.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        // The admin chose this password, so the user must replace it with
        // one only they know on first login.
        $user->forceFill(['must_change_password' => true])->save();

        AuditLogService::log($request->user(), 'user.created', $user, null, $user->toArray());

        return $this->success(new UserResource($user), 'User created.', 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        // UserPolicy::update() deliberately allows every authenticated user
        // to edit their *own* record (name/email/password). Role, directorate,
        // status and staff ID are privileged fields - without the gate below, an
        // examiner could PATCH /users/{self} with {"role":"superadmin"} and
        // escalate to a privileged account, so they are prohibited unless the
        // actor is a Superadmin (IT) (README RBAC: only they manage accounts).
        $mayEditPrivilegedFields = $request->user()->role === UserRole::Superadmin;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'unique:users,email,' . $user->id],
            // Passwords never change through a generic update: it-admins use
            // POST /users/{user}/reset-password (issues a temporary password)
            // and users replace that via POST /me/password. Previously a
            // user could set a new password here without the current one.
            'password' => ['prohibited'],
            // Any role except Candidate - but never your own: the only
            // Superadmin (IT) must not lock everyone out of account management.
            'role' => $mayEditPrivilegedFields
                ? ['sometimes', Rule::in(UserRole::assignableInConsole()), function ($attribute, $value, $fail) use ($request, $user) {
                    if ($request->user()->is($user) && $value !== $user->role->value) {
                        $fail('You can\'t change your own role. Ask another Superadmin (IT).');
                    }
                }]
                : ['prohibited'],
            'directorate_id' => $mayEditPrivilegedFields
                ? ['sometimes', 'nullable', 'exists:directorates,id']
                : ['prohibited'],
            'status' => $mayEditPrivilegedFields
                ? ['sometimes', 'in:active,inactive']
                : ['prohibited'],
            'staff_id' => $mayEditPrivilegedFields
                ? ['sometimes', 'nullable', 'string', 'max:50', 'unique:users,staff_id,' . $user->id]
                : ['prohibited'],
        ]);

        // Examiners and exam moderators work in exactly one directorate;
        // Superadmins (IT) in none. Check the combination the user will end up with.
        $role = UserRole::from($data['role'] ?? $user->role->value);
        $directorate = array_key_exists('directorate_id', $data) ? $data['directorate_id'] : $user->directorate_id;
        if ($role === UserRole::Superadmin) {
            $data['directorate_id'] = null;
        } elseif ($directorate === null) {
            return $this->error('The given data was invalid.', [
                'directorate_id' => ['Choose the directorate they work in.'],
            ], 422);
        }

        $old = $user->toArray();
        $user->update($data);

        AuditLogService::log($request->user(), 'user.updated', $user, $old, $user->toArray());

        return $this->success(new UserResource($user->load('directorate')), 'User updated.');
    }

    /**
     * Lift a login lockout (see AuthController::login) and reset the
     * consecutive failed-attempt count.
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
     * Password recovery: an it-admin issues a temporary password. This also
     * clears any lockout (the admin has dealt with the user directly), ends
     * all existing sessions/tokens, and forces the user to choose their own
     * password at next login.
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
     * Lost or replaced phone: remove the user's authenticator enrolment so
     * they set it up again at next login. Ends all their sessions/tokens.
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

        $old = $user->toArray();
        $user->delete();

        AuditLogService::log($request->user(), 'user.deleted', $user, $old, null);

        return $this->success(null, 'User deleted.');
    }
}

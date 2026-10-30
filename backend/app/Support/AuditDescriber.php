<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Turns audit_logs rows into what the IT admin console shows: who the event
 * concerns, who did it, and a plain-language sentence. Only account and
 * organisation events are described here; the console never shows
 * question or exam content.
 */
class AuditDescriber
{
    /** Audit actions that are sign-in attempts (shown on Sign-in history). */
    public const SIGN_IN_ACTIONS = ['auth.login', 'auth.login.failed'];

    /** Entity types that belong in the IT admin activity log. */
    public const ACCOUNT_ENTITIES = ['user', 'directorate', 'job_role', 'subject', 'department', 'quiz_invitation'];

    /** Audit actions that record candidate quiz sign-in activity. */
    public const CANDIDATE_SESSION_ACTIONS = [
        'quiz.candidate_signed_in',
        'quiz.candidate_signed_out',
        'quiz.candidate_code_wrong',
    ];

    private const SENTENCES = [
        'user.created' => 'Account created',
        'user.updated' => 'Details updated',
        'user.deleted' => 'Account deleted',
        'user.unlocked' => 'Account unlocked',
        'user.password_reset' => 'Temporary password issued',
        'user.two_factor_reset' => 'Authenticator reset',
        'auth.account.locked' => 'Locked after too many failed attempts',
        'auth.two_factor.enabled' => 'Authenticator linked',
        'auth.passkey.enabled' => 'Passkey registered',
        'user.passkey_deleted' => 'Passkey removed',
        'quiz.candidate_signed_in' => 'Signed in to a quiz',
        'quiz.candidate_signed_out' => 'Signed out of a quiz',
        'quiz.candidate_code_wrong' => 'Entered the wrong access code',
        'auth.password_changed' => 'Chose their own password',
        'directorate.created' => 'Directorate created',
        'directorate.updated' => 'Directorate updated',
        'directorate.deleted' => 'Directorate deleted',
        'job_role.created' => 'Job role added',
        'job_role.updated' => 'Job role updated',
        'job_role.deleted' => 'Job role removed',
        'subject.created' => 'Subject added',
        'subject.updated' => 'Subject updated',
        'subject.deleted' => 'Subject removed',
        'department.created' => 'Department created',
        'department.updated' => 'Department updated',
        'department.deleted' => 'Department deleted',
    ];

    private const SIGN_IN_RESULTS = [
        'invalid_credentials' => 'Wrong password',
        'invalid_two_factor_code' => 'Wrong code',
        'invalid_passkey' => 'Wrong passkey',
        'account_locked' => 'Account locked',
        'account_inactive' => 'Account deactivated',
    ];

    /**
     * @param Collection<int, AuditLog> $logs
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function activity(Collection $logs): Collection
    {
        $people = self::people($logs);

        return $logs->map(function (AuditLog $log) use ($people) {
            $subject = $log->entity_type === 'user' ? $people->get($log->entity_id) : null;
            $values = $log->new_values ?? $log->old_values ?? [];

            return [
                'id' => $log->id,
                'action' => $log->action,
                'description' => self::sentence($log, $values),
                'subject' => $subject ? self::person($subject) : null,
                'actor' => $log->user_id ? self::person($people->get($log->user_id)) : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param Collection<int, AuditLog> $logs
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function signIns(Collection $logs): Collection
    {
        $people = self::people($logs);

        return $logs->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'user' => $log->user_id ? self::person($people->get($log->user_id)) : null,
            // Unknown emails are recorded too, so show what was typed.
            'email' => $log->new_values['email'] ?? null,
            'succeeded' => $log->action === 'auth.login',
            'result' => $log->action === 'auth.login'
                ? 'Signed in'
                : (self::SIGN_IN_RESULTS[$log->new_values['reason'] ?? ''] ?? 'Failed'),
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);
    }

    private static function sentence(AuditLog $log, array $values): string
    {
        $base = self::SENTENCES[$log->action] ?? ucfirst(str_replace(['.', '_'], ' ', $log->action));
        $name = $values['name'] ?? null;

        return in_array($log->entity_type, ['directorate', 'job_role', 'subject', 'department'], true) && $name
            ? "{$base}: {$name}"
            : $base;
    }

    /**
     * Everyone referenced by these rows (actors and subjects), deleted ones included.
     */
    private static function people(Collection $logs): Collection
    {
        $ids = $logs->pluck('user_id')
            ->merge($logs->where('entity_type', 'user')->pluck('entity_id'))
            ->filter()
            ->unique();

        return User::withTrashed()->with('directorate')->whereIn('id', $ids)->get()->keyBy('id');
    }

    private static function person(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'directorate' => $user->directorate?->name,
        ];
    }
}

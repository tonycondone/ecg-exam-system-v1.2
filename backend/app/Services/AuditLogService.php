<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request as RequestFacade;

class AuditLogService
{
    /**
     * Record an audit trail entry. $model may be an Eloquent model instance
     * (its morph-friendly short name and key are extracted automatically)
     * or a plain string entity type when no concrete model is available.
     */
    public static function log(
        ?User $user,
        string $action,
        Model|string $model,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): AuditLog {
        [$entityType, $entityId] = $model instanceof Model
            ? [self::entityTypeFor($model), $model->getKey()]
            : [$model, null];

        $request = RequestFacade::instance();

        return AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * Record a failed authorization attempt (policy Gate check returning
     * false, 403 abort). Captures the user, the action attempted, and the
     * entity being protected.
     */
    public static function logFailedAuthorization(
        ?User $user,
        string $action,
        Model|string $model,
    ): void {
        $request = RequestFacade::instance();

        AuditLog::create([
            'user_id' => $user?->id,
            'action' => 'authz.failed:' . $action,
            'entity_type' => $model instanceof Model
                ? self::entityTypeFor($model)
                : (string) $model,
            'entity_id' => $model instanceof Model ? $model->getKey() : null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * Record a failed authentication attempt (password mismatch or
     * inactive account).
     */
    public static function logFailedLogin(
        ?User $user,
        string $reason,
        ?string $email = null,
    ): void {
        $request = RequestFacade::instance();

        AuditLog::create([
            'user_id' => $user?->id,
            'action' => 'auth.login.failed',
            'entity_type' => 'auth',
            'entity_id' => null,
            'old_values' => null,
            'new_values' => [
                'email' => $email,
                'reason' => $reason,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    private static function entityTypeFor(Model $model): string
    {
        // Short, stable alias (e.g. "question" rather than
        // "App\Models\Question") so audit rows survive future namespace
        // refactors.
        $class = class_basename($model);

        return \Illuminate\Support\Str::snake($class);
    }
}

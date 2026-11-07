<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'staff_id',
        'password',
        'role',
        'directorate_id',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_last_used_step',
        'session_version',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_at' => 'datetime',
            'failed_login_attempts' => 'integer',
            'must_change_password' => 'boolean',
            // Encrypted at rest with APP_KEY: a database leak alone does not
            // expose the TOTP seeds.
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_step' => 'integer',
            'session_version' => 'integer',
            // Password is hashed automatically on assignment via this cast
            // (Laravel 10+), so `Hash::make()` is never needed at the call
            // site when creating/updating users.
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function createdQuestions(): HasMany
    {
        return $this->hasMany(Question::class, 'created_by');
    }

    public function questionVersions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'created_by');
    }

    public function approvalsGiven(): HasMany
    {
        return $this->hasMany(Approval::class, 'reviewer_id');
    }

    public function generatedSets(): HasMany
    {
        return $this->hasMany(GeneratedSet::class, 'generated_by');
    }

    /**
     * Stable shape of a user row as recorded in audit log new_values/old_values,
     * so columns added later do not silently expand the payload.
     */
    public function toArrayWithDefaults(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'staff_id' => $this->staff_id,
            'role' => $this->role?->value,
            'directorate_id' => $this->directorate_id,
            'status' => $this->status,
            'must_change_password' => $this->must_change_password,
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(WebauthnCredential::class);
    }

    protected static function booted(): void
    {
        // Cut off every existing session and bearer token the moment an
        // account is deactivated, locked or deleted - not just at next login.
        // (EnsureAccountIsActive also rejects such users on each request;
        // this makes the revocation immediate and leaves no live tokens.)
        static::updated(function (User $user) {
            $deactivated = $user->wasChanged('status') && $user->status !== 'active';
            $locked = $user->wasChanged('locked_at') && $user->locked_at !== null;

            if ($deactivated || $locked) {
                $user->revokeAllAccess();
            }
        });

        static::deleted(fn (User $user) => $user->revokeAllAccess());
    }

    /**
     * End all of this user's API tokens and login sessions, wherever the
     * sessions are stored: tokens are deleted, and bumping session_version
     * makes EnsureSessionIsCurrent sign out every existing session on its
     * next request.
     */
    public function revokeAllAccess(): void
    {
        $this->tokens()->delete();
        $this->bumpSessionVersion();

        // With database sessions, also remove the rows straight away (tidier,
        // and nothing is left to read). Other stores rely on the version alone.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->delete();
        }
    }

    /**
     * Invalidate every session signed in before now. Uses a plain query (no
     * model events) because it runs from inside the `updated` event below.
     */
    public function bumpSessionVersion(): int
    {
        DB::table($this->getTable())->where($this->getKeyName(), $this->getKey())->increment('session_version');

        $version = (int) DB::table($this->getTable())->where($this->getKeyName(), $this->getKey())->value('session_version');
        $this->setAttribute('session_version', $version);
        $this->syncOriginalAttribute('session_version');

        return $version;
    }

    /**
     * One status for the IT admin console, most urgent first:
     * deactivated -> locked -> pending (still on a temporary password or
     * hasn't linked an authenticator) -> active. Mirrored in SQL by
     * scopeWithAccountStatus() so lists can be filtered the same way.
     */
    public function accountStatus(): string
    {
        return match (true) {
            $this->status !== 'active' => 'deactivated',
            $this->isLocked() => 'locked',
            $this->must_change_password || ! $this->hasTwoFactorEnabled() => 'pending',
            default => 'active',
        };
    }

    public function scopeWithAccountStatus(Builder $query, string $status): Builder
    {
        // Mirrors accountStatus()/hasTwoFactorEnabled(): fully enrolled is
        // (authenticator secret confirmed) OR an enrolled passkey - so a
        // passkey-only account is active even though two_factor_confirmed_at
        // ("the TOTP app was proven") stays null.
        $enrolled = fn (Builder $q) => $q
            ->where(fn (Builder $s) => $s->whereNotNull('two_factor_secret')->whereNotNull('two_factor_confirmed_at'))
            ->orWhereHas('passkeys');
        $notEnrolled = fn (Builder $q) => $q
            ->where(fn (Builder $s) => $s->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'))
            ->whereDoesntHave('passkeys');

        return match ($status) {
            'deactivated' => $query->where('status', '!=', 'active'),
            'locked' => $query->where('status', 'active')->whereNotNull('locked_at'),
            'pending' => $query->where('status', 'active')->whereNull('locked_at')
                ->where(fn (Builder $q) => $q->where('must_change_password', true)->orWhere($notEnrolled)),
            'active' => $query->where('status', 'active')->whereNull('locked_at')
                ->where('must_change_password', false)->where($enrolled),
            default => $query,
        };
    }

    /**
     * Adds `last_login_at` (latest successful sign-in in the audit log) as a
     * subquery column, so lists get it without one query per row.
     */
    public function scopeWithLastLogin(Builder $query): Builder
    {
        return $query->addSelect([
            'last_login_at' => AuditLog::query()
                ->select('created_at')
                ->whereColumn('audit_logs.user_id', 'users.id')
                ->where('action', 'auth.login')
                ->latest('created_at')
                ->limit(1),
        ]);
    }

    /**
     * A TOTP authenticator app (Microsoft Authenticator-style) is enrolled.
     */
    public function hasAuthenticatorApp(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->hasAuthenticatorApp() || $this->hasPasskey();
    }

    public function hasPasskey(): bool
    {
        return $this->passkeys()->exists();
    }

    /**
     * Remove the authenticator enrolment and every passkey so the user sets
     * up a second factor again at their next login (lost/replaced phone or
     * laptop: a passkey left on it must not keep working). Also ends every
     * session/token.
     */
    public function resetTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();

        $this->passkeys()->delete();

        $this->revokeAllAccess();
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * Record a failed login and lock the account once the consecutive
     * failure count reaches the configured maximum. The increment is done
     * in SQL so parallel attempts cannot both read the same old count.
     * Returns true if this failure locked the account.
     */
    public function registerFailedLogin(): bool
    {
        $this->increment('failed_login_attempts');

        // Re-read the stored count: increment() only bumps this in-memory
        // copy, which may be stale if another attempt landed in parallel.
        $this->failed_login_attempts = (int) static::whereKey($this->getKey())
            ->value('failed_login_attempts');

        if ($this->failed_login_attempts >= (int) config('app.login_max_attempts', 3)) {
            $this->forceFill(['locked_at' => now()])->save();

            return true;
        }

        return false;
    }

    public function clearFailedLogins(): void
    {
        $this->forceFill(['failed_login_attempts' => 0, 'locked_at' => null])->save();
    }

    public function isModerator(): bool
    {
        return $this->role === UserRole::Moderator;
    }

    public function isInvigilator(): bool
    {
        return $this->role === UserRole::Invigilator;
    }

    public function isSuperadmin(): bool
    {
        return $this->role === UserRole::Superadmin;
    }

    public function isExaminer(): bool
    {
        return $this->role === UserRole::Examiner;
    }
}

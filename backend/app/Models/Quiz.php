<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A recruitment test run by an exam moderator for one job role in their
 * directorate. The paper is a drawn question set (frozen question versions,
 * fixed order); candidates sit it between opens_at and closes_at, with
 * duration_minutes each from the moment they start.
 */
class Quiz extends Model
{
    use HasFactory;

    public const DEFAULT_PASS_MARK = 80;

    /** Longest time allowed for one sitting. */
    public const MAX_DURATION_MINUTES = 300;

    protected $fillable = [
        'directorate_id',
        'job_role_id',
        'generated_set_id',
        'created_by',
        'title',
        'instructions',
        'duration_minutes',
        'opens_at',
        'closes_at',
        'pass_mark_percent',
    ];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'duration_minutes' => 'integer',
            'pass_mark_percent' => 'integer',
        ];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function jobRole(): BelongsTo
    {
        return $this->belongsTo(JobRole::class);
    }

    public function questionSet(): BelongsTo
    {
        return $this->belongsTo(GeneratedSet::class, 'generated_set_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(QuizInvitation::class);
    }

    public function attempts(): HasManyThrough
    {
        return $this->hasManyThrough(QuizAttempt::class, QuizInvitation::class);
    }

    /**
     * scheduled (before opens_at), open, or closed (after closes_at).
     */
    public function status(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $now->lt($this->opens_at) => 'scheduled',
            $now->gt($this->closes_at) => 'closed',
            default => 'open',
        };
    }

    /**
     * Once any candidate has started, the paper, timing and pass mark are
     * fixed so every result is comparable.
     */
    public function hasStarted(): bool
    {
        return $this->attempts()->exists();
    }
}

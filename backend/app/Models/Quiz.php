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
 * directorate. Candidates sit it between opens_at and closes_at, with
 * duration_minutes each from the moment they start.
 *
 * The questions (question_mode):
 *   set     the same paper for everyone: a drawn question set (frozen
 *           question versions, fixed order)
 *   random  a different paper for each candidate, drawn when they start:
 *           draw_counts easy / medium / hard approved questions of the job
 *           role (or of subject_id only), least-used first, shuffled
 */
class Quiz extends Model
{
    use HasFactory;

    public const MODE_SET = 'set';

    public const MODE_RANDOM = 'random';

    public const DEFAULT_PASS_MARK = 80;

    /** Longest time allowed for one sitting. */
    public const MAX_DURATION_MINUTES = 300;

    protected $fillable = [
        'directorate_id',
        'job_role_id',
        'question_mode',
        'generated_set_id',
        'draw_counts',
        'subject_id',
        'created_by',
        'title',
        'instructions',
        'duration_minutes',
        'opens_at',
        'closes_at',
        'pass_mark_percent',
        'requires_safe_exam_browser',
    ];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'duration_minutes' => 'integer',
            'pass_mark_percent' => 'integer',
            'requires_safe_exam_browser' => 'boolean',
            'draw_counts' => 'array',
        ];
    }

    public function isRandom(): bool
    {
        return $this->question_mode === self::MODE_RANDOM;
    }

    /**
     * How many questions each candidate gets.
     */
    public function questionCount(): int
    {
        return $this->isRandom()
            ? array_sum(array_map('intval', $this->draw_counts ?? []))
            : (int) $this->questionSet?->question_count;
    }

    /**
     * All question versions on this quiz's question set, in paper order.
     */
    public function questionVersions(): HasManyThrough
    {
        return $this->hasManyThrough(
            GeneratedSetQuestion::class,
            GeneratedSet::class,
            'id',
            'generated_set_id',
            'generated_set_id',
            'id',
        )->orderBy('generated_set_questions.position');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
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

    /**
     * Stable shape of a quiz row as recorded in audit log new_values/old_values,
     * so columns added later do not silently expand the payload.
     */
    public function toArrayWithDefaults(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'question_mode' => $this->question_mode,
            'generated_set_id' => $this->generated_set_id,
            'draw_counts' => $this->draw_counts,
            'subject_id' => $this->subject_id,
            'directorate_id' => $this->directorate_id,
            'job_role_id' => $this->job_role_id,
            'created_by' => $this->created_by,
            'duration_minutes' => $this->duration_minutes,
            'opens_at' => $this->opens_at?->toIso8601String(),
            'closes_at' => $this->closes_at?->toIso8601String(),
            'pass_mark_percent' => $this->pass_mark_percent,
            'requires_safe_exam_browser' => $this->requires_safe_exam_browser,
        ];
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(QuizInvitation::class);
    }

    public function notes(): HasManyThrough
    {
        return $this->hasManyThrough(QuizInvitationNote::class, QuizInvitation::class);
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

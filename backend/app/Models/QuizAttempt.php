<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A candidate sitting a quiz: at most one per invitation. The server's
 * deadline_at (start + duration, plus any extra time) is the real clock;
 * answers live in attempt_questions, saved as they are chosen.
 */
class QuizAttempt extends Model
{
    protected $fillable = [
        'quiz_invitation_id',
        'started_at',
        'deadline_at',
        'extra_minutes',
        'active_device_hash',
        'last_seen_at',
        'submitted_at',
        'submitted_via',
        'score',
        'max_score',
        'percent',
        'passed',
        'reopened_by',
    ];

    protected $hidden = [
        'active_device_hash',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'submitted_at' => 'datetime',
            'extra_minutes' => 'integer',
            'score' => 'integer',
            'max_score' => 'integer',
            'percent' => 'decimal:2',
            'passed' => 'boolean',
        ];
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(QuizInvitation::class, 'quiz_invitation_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class)->orderBy('position');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question as one candidate saw it (the frozen question version, at its
 * position) and the answer they chose. Created for every question when the
 * attempt starts, so saving an answer only fills in this row.
 */
class AttemptQuestion extends Model
{
    protected $fillable = [
        'quiz_attempt_id',
        'question_version_id',
        'position',
        'chosen_answer',
        'answered_at',
        'change_number',
        'is_correct',
    ];

    protected function casts(): array
    {
        return [
            'answered_at' => 'datetime',
            'position' => 'integer',
            'change_number' => 'integer',
            'is_correct' => 'boolean',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}

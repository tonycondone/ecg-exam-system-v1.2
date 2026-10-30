<?php

namespace App\Models;

use App\Enums\QuestionStatus;
use App\Support\QuestionText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    use HasFactory;

    protected $fillable = [
        'directorate_id',
        'job_role_id',
        'subject_id',
        'created_by',
        'current_version_id',
        'status',
        'submitted_at',
        'approved_at',
        'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuestionStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The duplicate check's fingerprint follows the current version's
        // text, however the version is changed (service, factory, seeder).
        static::saving(function (Question $question) {
            if ($question->isDirty('current_version_id')) {
                $text = QuestionVersion::whereKey($question->current_version_id)->value('question_text');
                $question->text_key = $text === null ? null : QuestionText::key($text);
            }
        });
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function jobRole(): BelongsTo
    {
        return $this->belongsTo(JobRole::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * Stable shape of a question row as recorded in audit log new_values/old_values,
     * so columns added later do not silently expand the payload.
     */
    public function toArrayWithDefaults(): array
    {
        return [
            'id' => $this->id,
            'directorate_id' => $this->directorate_id,
            'job_role_id' => $this->job_role_id,
            'subject_id' => $this->subject_id,
            'created_by' => $this->created_by,
            'current_version_id' => $this->current_version_id,
            'status' => $this->status?->value,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function generatedSetQuestions(): HasMany
    {
        return $this->hasMany(GeneratedSetQuestion::class);
    }
}

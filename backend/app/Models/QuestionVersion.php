<?php

namespace App\Models;

use App\Enums\Difficulty;
use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'question_id',
        'version_number',
        'question_text',
        'question_type',
        'options',
        'correct_answer',
        'marks',
        'difficulty',
        'explanation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'question_type' => QuestionType::class,
            'difficulty' => Difficulty::class,
            'marks' => 'integer',
            'version_number' => 'integer',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }
}

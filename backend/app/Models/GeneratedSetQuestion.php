<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneratedSetQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'generated_set_id',
        'question_id',
        'question_version_id',
        'position',
    ];

    public function generatedSet(): BelongsTo
    {
        return $this->belongsTo(GeneratedSet::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}

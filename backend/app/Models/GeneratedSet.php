<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GeneratedSet extends Model
{
    use HasFactory;

    protected $fillable = [
        'directorate_id',
        'job_role_id',
        'generated_by',
        'question_count',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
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

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * In paper order. Without the explicit order, MySQL may return them in
     * any order.
     */
    public function setQuestions(): HasMany
    {
        return $this->hasMany(GeneratedSetQuestion::class)->orderBy('position');
    }
}

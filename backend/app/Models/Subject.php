<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subject area within one job role, e.g. "Safety" for Linemen.
 * Questions are filed under a subject: Directorate -> Job role -> Subject.
 */
class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_role_id',
        'name',
        'description',
        'status',
    ];

    public function jobRole(): BelongsTo
    {
        return $this->belongsTo(JobRole::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}

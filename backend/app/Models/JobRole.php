<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents an organisational/exam category (e.g. "Power Systems
 * Engineer"), backed by the `job_roles` table. Named `JobRole` (rather than
 * `Role`) to avoid confusion with the `users.role` RBAC enum - see the
 * comment in the `job_roles` migration for the full rationale.
 */
class JobRole extends Model
{
    use HasFactory;

    protected $table = 'job_roles';

    protected $fillable = [
        'directorate_id',
        'name',
        'description',
        'status',
    ];

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function generatedSets(): HasMany
    {
        return $this->hasMany(GeneratedSet::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job role (designation) within a directorate, e.g. "Power Systems
 * Engineer". Questions are written for a job role (Directorate -> Job role
 * -> Subject -> Question) and random question sets are drawn per job role.
 * Backed by the `job_roles` table. Named `JobRole` (rather than `Role`) to
 * avoid confusion with the `users.role` RBAC enum - see the comment in the
 * `job_roles` migration for the full rationale.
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

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /**
     * Stable shape of a job role row as recorded in audit log new_values/old_values,
     * so columns added later do not silently expand the payload.
     */
    public function toArrayWithDefaults(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'status' => $this->status,
            'directorate_id' => $this->directorate_id,
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * Random question sets drawn for this job role.
     */
    public function generatedSets(): HasMany
    {
        return $this->hasMany(GeneratedSet::class);
    }
}

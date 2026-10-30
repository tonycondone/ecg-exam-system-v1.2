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

    /**
     * Stable shape of a subject row as recorded in audit log new_values/old_values,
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
            'job_role_id' => $this->job_role_id,
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Departments are the sub-units inside a directorate (e.g. "Overhead Lines",
 * "Substations", "Protection") - the scope used when a department is
 * responsible for a specific exam's content.
 */
class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'directorate_id',
        'name',
        'code',
        'description',
        'status',
    ];

    /**
     * Stable shape of a department row as recorded in audit log new_values/old_values,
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

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }
}

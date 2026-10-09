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

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }
}

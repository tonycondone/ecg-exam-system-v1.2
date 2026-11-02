<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Directorate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'description',
        'status',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Stable shape of a directorate row as recorded in audit log new_values/old_values,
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
        ];
    }

    public function jobRoles(): HasMany
    {
        return $this->hasMany(JobRole::class);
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

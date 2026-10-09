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

    public function jobRoles(): HasMany
    {
        return $this->hasMany(JobRole::class);
    }

    public function trainingPrograms(): HasMany
    {
        return $this->hasMany(TrainingProgram::class);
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

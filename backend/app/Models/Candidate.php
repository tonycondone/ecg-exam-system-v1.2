<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person invited to quizzes: an outside applicant or ECG staff (staff_id).
 * Not a user: candidates never sign in to the main system, only to a quiz
 * with their email and a personal access code. The same person (email) keeps
 * one record across every quiz they are invited to.
 */
class Candidate extends Model
{
    use HasFactory;

    protected $fillable = [
        'email',
        'name',
        'phone',
        'staff_id',
    ];

    public function invitations(): HasMany
    {
        return $this->hasMany(QuizInvitation::class);
    }
}

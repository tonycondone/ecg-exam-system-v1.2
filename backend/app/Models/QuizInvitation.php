<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A candidate invited to one quiz. Holds their personal access code (hashed,
 * like a password; the plain code only ever appears in the email, and is
 * null until the first email), whether the code email arrived, and the
 * wrong-code count that blocks guessing.
 */
class QuizInvitation extends Model
{
    /** email_status values */
    public const EMAIL_NOT_SENT = 'not_sent';

    public const EMAIL_QUEUED = 'queued';

    public const EMAIL_SENT = 'sent';

    public const EMAIL_FAILED = 'failed';

    protected $fillable = [
        'quiz_id',
        'candidate_id',
        'access_code_hash',
        'email_status',
        'email_error',
        'email_sent_at',
        'failed_code_attempts',
        'blocked_until',
        'imported_by',
    ];

    protected $hidden = [
        'access_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_sent_at' => 'datetime',
            'blocked_until' => 'datetime',
            'failed_code_attempts' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function attempt(): HasOne
    {
        return $this->hasOne(QuizAttempt::class);
    }
}

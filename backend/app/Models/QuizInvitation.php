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

    /** Wrong codes in a row before sign-in is blocked (until a new code is sent). */
    public const MAX_CODE_ATTEMPTS = 5;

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
        'session_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_sent_at' => 'datetime',
            'blocked_until' => 'datetime',
            'last_signed_in_at' => 'datetime',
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

    public function isBlocked(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isFuture();
    }
}

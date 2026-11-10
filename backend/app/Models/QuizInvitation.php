<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    /**
     * The number of alphanumeric characters in an access code (shown as
     * XXXX-XXXX, two groups of four).
     */
    public const CODE_LENGTH = 8;

    /**
     * Example access code shown to candidates in error messages and help text.
     * Matches the format produced by AccessCode::generate() (two groups of four
     * alphanumeric characters separated by a hyphen), so validation error text
     * and the code example stay consistent.
     */
    public const ACCESS_CODE_EXAMPLE = 'K7PM-Q2XD';

    /**
     * Atomically bump the consecutive wrong-code count. Returns the new count.
     *
     * The increment is done in SQL so two concurrent sign-in attempts cannot
     * both read the same old count, and the re-read tells us whether this
     * attempt crossed the block threshold.
     */
    public function registerFailedCodeAttempt(): int
    {
        $this->increment('failed_code_attempts');

        // Re-read the stored count: increment() only bumps this in-memory copy,
        // which may be stale if another attempt landed in parallel.
        $this->failed_code_attempts = (int) static::whereKey($this->getKey())
            ->value('failed_code_attempts');

        return $this->failed_code_attempts;
    }

    /**
     * Clear the wrong-code count and unblock the invitation (called when a
     * valid code is entered, or when a moderator sends a fresh code).
     */
    public function resetFailedCodeAttempts(): void
    {
        $this->forceFill(['failed_code_attempts' => 0, 'blocked_until' => null])->save();
    }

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

    /**
     * Test-day notes from the invigilator, oldest first.
     */
    public function notes(): HasMany
    {
        return $this->hasMany(QuizInvitationNote::class)->oldest()->oldest('id');
    }

    public function isBlocked(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isFuture();
    }

    /**
     * Convenience flag used by the candidate sign-in flow: the quiz is still
     * within its sit window, so a blocked invitation here is actively blocking
     * a candidate who is trying to sit the test.
     */
    public function isBlocking(): bool
    {
        return $this->isBlocked();
    }
}

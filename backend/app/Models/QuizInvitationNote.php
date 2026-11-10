<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invigilator's note about one candidate on test day. Shown in the quiz's
 * candidate list and the session report; never to the candidate.
 */
class QuizInvitationNote extends Model
{
    public const MAX_LENGTH = 500;

    protected $fillable = ['quiz_invitation_id', 'user_id', 'body'];

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(QuizInvitation::class, 'quiz_invitation_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

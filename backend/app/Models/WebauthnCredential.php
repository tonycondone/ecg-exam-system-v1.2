<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single enrolled passkey (WebAuthn credential). The public key is stored
 * as PEM exactly as the authenticator returned it, so lbuchs/webauthn can
 * verify later assertions without any server-side ceremony state.
 */
class WebauthnCredential extends Model
{
    protected $fillable = [
        'user_id',
        'credential_id',
        'public_key',
        'counter',
        'name',
        'aaguid',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'counter' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

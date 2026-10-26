<?php

namespace App\Support;

/**
 * A candidate's quiz access code: 8 characters shown as two groups
 * (K7PM-Q2XD), from letters and digits that can't be misread (no 0/O, 1/I/L).
 * 31^8, about 850 billion codes; with the wrong-code lockout that can't be
 * guessed. Stored only as a hash, like a password.
 */
class AccessCode
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return substr($code, 0, 4) . '-' . substr($code, 4);
    }
}

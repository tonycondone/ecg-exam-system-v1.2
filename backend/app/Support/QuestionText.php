<?php

namespace App\Support;

/**
 * When two questions count as the same: their text matches once letter case,
 * spacing and the closing punctuation are ignored, so
 * "What does PPE stand for?" and "what does  PPE stand for" are duplicates.
 */
class QuestionText
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return rtrim(trim($text), ' .?!:;');
    }

    /**
     * Stored on questions.text_key so duplicates are found with an index.
     */
    public static function key(string $text): string
    {
        return hash('sha256', self::normalize($text));
    }
}

<?php

namespace App\Enums;

enum QuestionType: string
{
    case Mcq = 'mcq';
    case TrueFalse = 'true_false';

    /**
     * Retired: questions are multiple choice or true/false only, and essay
     * questions were deleted (migration 000032). Kept so an older version of
     * a question that was once an essay still loads in its history; nothing
     * can create one (see creatable()).
     */
    case Essay = 'essay';

    /**
     * The types a question can be written as.
     */
    public static function creatable(): array
    {
        return [self::Mcq->value, self::TrueFalse->value];
    }
}

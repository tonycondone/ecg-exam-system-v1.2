<?php

namespace App\Enums;

enum AttemptResult: string
{
    case Pass = 'pass';
    case Fail = 'fail';
}

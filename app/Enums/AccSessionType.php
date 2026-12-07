<?php

declare(strict_types=1);

namespace App\Enums;

enum AccSessionType: string
{
    case Practice = 'P';
    case Qualifying = 'Q';
    case Race = 'R';
}

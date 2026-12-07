<?php

declare(strict_types=1);

namespace App\Enums;

enum AccCarClass: string
{
    case Gt3 = 'GT3';
    case Gt4 = 'GT4';
    case Gt2 = 'GT2';
    case Gtc = 'GTC';
    case Tcx = 'TCX';
    case FreeForAll = 'FreeForAll';
}

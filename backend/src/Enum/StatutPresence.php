<?php

namespace App\Enum;

enum StatutPresence: string
{
    case PRESENT  = 'PRESENT';
    case ABSENT   = 'ABSENT';
    case RETARD   = 'RETARD';
    case JUSTIFIE = 'JUSTIFIE';
}

<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutRapport: string
{
    case NON_DEPOSE = 'NON_DEPOSE';
    case DEPOSE = 'DEPOSE';
    case VALIDE = 'VALIDE';
    case A_CORRIGER = 'A_CORRIGER';
}

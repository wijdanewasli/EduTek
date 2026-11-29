<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutDemande: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case EN_COURS = 'EN_COURS';
    case VALIDEE = 'VALIDEE';
    case REFUSEE = 'REFUSEE';
}

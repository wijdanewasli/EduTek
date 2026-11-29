<?php

namespace App\Enum;

enum RoleType: string
{
    case ETUDIANT       = 'ETUDIANT';
    case ENSEIGNANT     = 'ENSEIGNANT';
    case ADMINISTRATEUR = 'ADMINISTRATEUR';
}

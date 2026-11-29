<?php

namespace App\Enum;

enum CibleAnnonce: string
{
    case TOUS        = 'TOUS';
    case ENSEIGNANTS = 'ENSEIGNANTS';
    case ETUDIANTS   = 'ETUDIANTS';
    case CLASSE      = 'CLASSE';
}

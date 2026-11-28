<?php

declare(strict_types=1);

namespace App\Enum;

enum TypeRessource: string
{
    case PDF = 'PDF';
    case VIDEO = 'VIDEO';
    case LIEN = 'LIEN';
}
<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutEvenement: string
{
    case Prevu = 'prevu';
    case Termine = 'termine';
    case Annule = 'annule';
}

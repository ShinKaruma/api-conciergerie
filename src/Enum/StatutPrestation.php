<?php

namespace App\Enum;

enum StatutPrestation: string
{
    case PREVUE = 'PREVUE';
    case REALISEE = 'REALISEE';
    case ANNULEE = 'ANNULEE';
}
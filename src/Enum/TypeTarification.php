<?php

namespace App\Enum;

enum TypeTarification: string
{
    case GRATUIT = 'GRATUIT';
    case UNITE = 'UNITE';
    case HORAIRE = 'HORAIRE';
    case PERSONNALISE = 'PERSONNALISE';
}
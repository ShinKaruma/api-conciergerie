<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RentalOverlap extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('Une location occupe déjà cet appartement aux horaires indiqués.');
    }
}

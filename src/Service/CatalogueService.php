<?php

namespace App\Service;

use App\Enum\TypeTarification;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class CatalogueService
{
    public function normaliserTarif(
        TypeTarification $type,
        ?int $tarif
    ): ?int {
        if ($tarif !== null && $tarif < 0) {
            throw new UnprocessableEntityHttpException(
                'Le tarif ne peut pas être négatif.'
            );
        }

        return match ($type) {
            TypeTarification::GRATUIT => 0,

            TypeTarification::PERSONNALISE => null,

            TypeTarification::UNITE,
            TypeTarification::HORAIRE => $tarif
                ?? throw new UnprocessableEntityHttpException(
                    'Un tarif est obligatoire pour ce type de tarification.'
                ),
        };
    }
}
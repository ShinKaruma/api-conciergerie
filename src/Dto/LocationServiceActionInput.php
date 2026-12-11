<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class LocationServiceActionInput
{
    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $dureeReelle = null;

    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $montantPersonnalise = null;
}

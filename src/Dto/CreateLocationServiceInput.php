<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateLocationServiceInput
{
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $locationId = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $serviceId = null;

    #[Assert\Range(min: 1, max: 2147483647)]
    public int $quantite = 1;
}
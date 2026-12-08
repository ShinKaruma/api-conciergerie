<?php

namespace App\Dto;

use App\Enum\TypeTarification;
use Symfony\Component\Validator\Constraints as Assert;

final class CreateServiceInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public string $nom = '';

    public ?string $description = null;

    #[Assert\NotNull]
    public ?TypeTarification $typeTarification = null;

    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $tarif = null;

    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $dureeEstimee = null;

    public bool $actif = true;
}

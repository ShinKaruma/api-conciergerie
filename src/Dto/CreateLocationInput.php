<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateLocationInput
{
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $appartementId = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $dateDebut = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $dateFin = null;

    #[Assert\Valid]
    public ?LocationTenantInput $locataire = null;
}

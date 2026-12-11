<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class LocationTenantInput
{
    #[Assert\Length(max: 255)]
    public string $nom = '';

    #[Assert\Length(max: 255)]
    public string $prenom = '';

    #[Assert\Length(max: 255)]
    public string $telephone = '';
}

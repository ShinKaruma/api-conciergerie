<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class AccountTicket
{
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    public string $digest;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $usedAt = null;

    public function __construct(
        string $token,
        #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] public User $account,
        #[ORM\Column(length: 16)] public string $purpose,
        #[ORM\Column(length: 180)] public string $address,
        #[ORM\Column(length: 180)] public string $previousAddress,
        #[ORM\Column(length: 64)] public string $credentialDigest,
        #[ORM\Column] public \DateTimeImmutable $expiresAt,
    ) {
        $this->digest = hash('sha256', $token);
    }
}

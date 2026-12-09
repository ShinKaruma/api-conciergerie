<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class CommercialEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] public Conciergerie $agency,
        #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] public PlatformAdmin $actor,
        #[ORM\Column(length: 32)] public string $event,
        #[ORM\Column] public array $changes = [],
        #[ORM\Column(nullable: true)] public ?int $receivedCents = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}

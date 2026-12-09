<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class AccessRequest
{
    public const STATES = ['NEW', 'REVIEW', 'ACCEPTED', 'DECLINED', 'ARCHIVED'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 16, options: ['default' => 'NEW'])]
    public string $state = 'NEW';

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $internalNotes = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 160)] public string $contact,
        #[ORM\Column(length: 180)] public string $email,
        #[ORM\Column(length: 160)] public string $agency,
        #[ORM\Column] public int $staffCount,
        #[ORM\Column] public int $apartmentCount,
        #[ORM\Column(type: 'text')] public string $message,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}

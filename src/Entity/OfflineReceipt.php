<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'offline_receipt')]
final class OfflineReceipt
{
    #[ORM\Id]
    #[ORM\Column]
    private int $agencyId;

    #[ORM\Id]
    #[ORM\Column]
    private int $actorId;

    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private string $operationId;

    #[ORM\Column(length: 64)]
    private string $fingerprint;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $statusCode = null;

    #[ORM\Column(nullable: true)]
    private ?int $entityId = null;

    #[ORM\Column(nullable: true)]
    private ?int $revision = null;

    #[ORM\Column(nullable: true)]
    private ?int $conflictId = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $outcome = null;
}

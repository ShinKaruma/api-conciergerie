<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'offline_conflict')]
#[ORM\UniqueConstraint(name: 'offline_conflict_operation', columns: ['agency_id', 'actor_id', 'operation_id'])]
final class OfflineConflict
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $agencyId;

    #[ORM\Column]
    private int $actorId;

    #[ORM\Column(length: 36)]
    private string $operationId;

    #[ORM\Column(length: 32)]
    private string $resource;

    #[ORM\Column]
    private int $entityId;

    #[ORM\Column(length: 120)]
    private string $action;

    #[ORM\Column]
    private int $baseRevision;

    #[ORM\Column]
    private int $serverRevision;

    #[ORM\Column(type: Types::TEXT)]
    private string $comparison;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $resolvedBy = null;

    #[ORM\Column(nullable: true)]
    private ?int $resolvedRevision = null;
}

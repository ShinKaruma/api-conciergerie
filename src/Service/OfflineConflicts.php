<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Appartement;
use App\Entity\Location;
use App\Entity\LocationService;
use App\Entity\Service;
use App\Entity\User;
use App\Security\DataAccessService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

final class OfflineConflicts
{
    public const RESOURCES = [
        'appartements' => Appartement::class,
        'locations' => Location::class,
        'location_services' => LocationService::class,
        'services' => Service::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DataAccessService $access,
    ) {
    }

    public function record(array $scope, string $resource, object $entity, int $base, Request $request): int
    {
        $proposal = json_decode($request->getContent(), true);
        $proposal = is_array($proposal) ? $proposal : [];
        if ($entity instanceof Location) {
            $fields = [
                'dateDebut' => $entity->getDateDebut()?->format(DATE_ATOM),
                'dateFin' => $entity->getDateFin()?->format(DATE_ATOM),
            ];
            $patch = [];
            foreach ($fields as $field => $unused) {
                if (isset($proposal[$field]) && is_string($proposal[$field]) && strlen($proposal[$field]) <= 35) {
                    try {
                        $patch[$field] = (new \DateTimeImmutable($proposal[$field]))->format(DATE_ATOM);
                    } catch (\Exception) {
                        continue;
                    }
                }
            }
        } elseif ($entity instanceof LocationService) {
            $fields = ['statut' => $entity->getStatut()->value];
            $patch = ['statut' => str_ends_with($request->getPathInfo(), '/realiser') ? 'REALISEE' : 'ANNULEE'];
        } elseif ($entity instanceof Appartement) {
            $fields = ['nom' => $entity->getNom(), 'nbKitDispo' => $entity->getNbKitDispo()];
            $patch = self::selectValues($proposal, ['nom', 'nbKitDispo']);
        } elseif ($entity instanceof Service) {
            $fields = [
                'nom' => $entity->getNom(), 'actif' => $entity->isActif(), 'tarif' => $entity->getTarif(),
                'typeTarification' => $entity->getTypeTarification()->value,
                'dureeEstimee' => $entity->getDureeEstimee(),
            ];
            $patch = self::selectValues($proposal, array_keys($fields));
        } else {
            $fields = [];
            $patch = [];
        }

        return (int) $this->em->getConnection()->fetchOne(
            'INSERT INTO offline_conflict (agency_id, actor_id, operation_id, resource, entity_id, action,
                base_revision, server_revision, comparison, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
            [...$scope, $resource, $entity->getId(), self::action($request), $base, $entity->getRevision(),
                json_encode(['server' => $fields, 'proposed' => $patch], JSON_THROW_ON_ERROR), self::now()],
        );
    }

    public function forUser(User $user, int $after): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT * FROM offline_conflict WHERE agency_id = ? AND id > ?
            AND (resolved_at IS NULL OR actor_id = ?) ORDER BY id LIMIT 200',
            [$user->getConciergerie()->getId(), $after, $user->getId()],
        );
        $visible = [];
        foreach ($rows as $row) {
            if (!$this->canSee($user, $row)) {
                if ((int) $row['actor_id'] === $user->getId()) {
                    $visible[] = ['id' => (int) $row['id'], 'outcome' => 'target_unavailable', 'resolved' => true];
                }
                continue;
            }
            $visible[] = [
                'id' => (int) $row['id'], 'entityId' => (int) $row['entity_id'], 'resource' => $row['resource'],
                'actorId' => (int) $row['actor_id'], 'baseRevision' => (int) $row['base_revision'],
                'serverRevision' => (int) $row['server_revision'],  'createdAt' => str_replace(' ', 'T', $row['created_at']).'Z',
                'resolved' => $row['resolved_at'] !== null,
                'action' => strtok($row['action'], ' '),
                'resolvedAt' => $row['resolved_at'] === null ? null : str_replace(' ', 'T', $row['resolved_at']).'Z',
                'outcome' => $row['resolved_at'] === null ? 'open'
                    : ($row['resolved_revision'] === null ? 'server_kept' : 'proposal_applied'),
                'resolvedRevision' => $row['resolved_revision'] === null ? null : (int) $row['resolved_revision'],
                'comparison' => json_decode($row['comparison'], true, flags: JSON_THROW_ON_ERROR),
            ];
        }
        $last = end($rows);

        return ['items' => $visible, 'next' => count($rows) === 200 ? (int) $last['id'] : null];
    }

    public function claimResolution(User $user, int $id, Request $request): bool
    {
        $row = $this->find($user, $id);
        if (!$row || $row['action'] !== self::action($request) || !$this->canResolve($user, $row)) {
            return false;
        }

        return $this->close($user, $id);
    }

    public function recordResolutionRevision(int $id, int $revision): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE offline_conflict SET resolved_revision = ? WHERE id = ?',
            [$revision, $id],
        );
    }

    public function dismiss(User $user, int $id): ?bool
    {
        $row = $this->find($user, $id);
        if (!$row || !$this->canResolve($user, $row)) return null;

        return $this->close($user, $id);
    }

    private function find(User $user, int $id): array|false
    {
        return $this->em->getConnection()->fetchAssociative(
            'SELECT * FROM offline_conflict WHERE id = ? AND agency_id = ?',
            [$id, $user->getConciergerie()->getId()],
        );
    }

    private function canSee(User $user, array $row): bool
    {
        $entity = $this->em->find(self::RESOURCES[$row['resource']], (int) $row['entity_id']);

        return $entity !== null && $this->access->canAccess($user, $entity);
    }

    private function canResolve(User $user, array $row): bool
    {
        return $this->canSee($user, $row)
            && (!in_array($row['resource'], ['location_services', 'services'], true) || $user->getTypeUser() === 'CONCIERGE');
    }

    private function close(User $user, int $id): bool
    {
        return $this->em->getConnection()->executeStatement(
            'UPDATE offline_conflict SET resolved_at = ?, resolved_by = ?
            WHERE id = ? AND agency_id = ? AND resolved_at IS NULL',
            [self::now(), $user->getId(), $id, $user->getConciergerie()->getId()],
        ) === 1;
    }

    private static function selectValues(array $proposal, array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $proposal)) continue;
            $value = $proposal[$field];
            if ($value === null || is_bool($value) || is_int($value) || (is_string($value) && strlen($value) <= 255)) {
                $result[$field] = $value;
            }
        }

        return $result;
    }

    private static function action(Request $request): string
    {
        return $request->getMethod().' '.$request->getPathInfo();
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

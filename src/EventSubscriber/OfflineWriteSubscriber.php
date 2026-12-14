<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\OfflineConflicts;
use App\Service\RentalOverlap;
use App\Entity\LocationService;
use App\Entity\Service;
use App\Entity\User;
use App\Security\DataAccessService;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class OfflineWriteSubscriber implements EventSubscriberInterface
{
    private const TRANSACTION = '_offline_receipt_transaction';


    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly DataAccessService $access,
        private readonly OfflineConflicts $conflicts,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['begin', 6],
            KernelEvents::EXCEPTION => ['classify', 100],
            KernelEvents::RESPONSE => ['finish', -128],
            KernelEvents::FINISH_REQUEST => ['cancel', -128],
        ];
    }

    public function begin(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $key = $request->headers->get('Idempotency-Key');
        if ($key === null || !in_array($request->getMethod(), ['POST', 'PATCH', 'DELETE'], true)) {
            return;
        }
        $ownerCreation = $request->isMethod('POST') && $request->getPathInfo() === '/api/proprietaires';
        $route = [];
        if (!$ownerCreation && !preg_match('~^/api/(appartements|locations|location_services|services)(?:/([1-9]\d{0,9})(?:/(realiser|annuler))?)?$~D', $request->getPathInfo(), $route)) {
            return;
        }
        $user = $this->security->getUser();
        $class = $ownerCreation ? \App\Entity\Proprietaire::class : OfflineConflicts::RESOURCES[$route[1]];
        $id = isset($route[2]) ? (int) $route[2] : null;
        $version = $request->headers->get('X-Base-Revision');
        $resolution = $request->headers->get('X-Resolve-Conflict');
        if (!$user instanceof User || !$user->getId() || !$user->getConciergerie()?->getId()) {
            $event->setResponse(self::error('forbidden', 403));
            return;
        }
        if ($ownerCreation && $user->getTypeUser() !== 'CONCIERGE') {
            $event->setResponse(self::error('forbidden', 403));
            return;
        }
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $key)
            || ($id !== null && ($id > 2147483647 || !is_string($version)
                || !preg_match('/^[1-9]\d{0,9}$/D', $version) || (int) $version > 2147483647))
            || ($id === null && $version !== null)
            || ($resolution !== null && ($id === null || !preg_match('/^[1-9]\d{0,8}$/D', $resolution)))) {
            $event->setResponse(self::error('invalid_offline_headers', 400));
            return;
        }

        $fingerprint = hash('sha256', json_encode([
            $request->getMethod(), $request->getRequestUri(), $request->headers->get('Content-Type'),
            $version, $resolution, hash('sha256', $request->getContent()),
        ], JSON_THROW_ON_ERROR));
        $scope = [$user->getConciergerie()->getId(), $user->getId(), strtolower($key)];
        $connection = $this->em->getConnection();
        $level = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        $request->attributes->set(self::TRANSACTION, [$level, $scope, $id, $resolution === null ? null : (int) $resolution]);

        try {
            // The unique key serializes duplicates, even across PHP workers.
            $inserted = $connection->executeStatement(
                'INSERT INTO offline_receipt (agency_id, actor_id, operation_id, fingerprint) VALUES (?, ?, ?, ?)
                ON CONFLICT (agency_id, actor_id, operation_id) DO NOTHING',
                [...$scope, $fingerprint],
            );
            if ($inserted === 0) {
                $receipt = $connection->fetchAssociative(
                    'SELECT fingerprint, status_code, entity_id, revision, conflict_id, outcome FROM offline_receipt
                    WHERE agency_id = ? AND actor_id = ? AND operation_id = ?',
                    $scope,
                );
                $this->rollback($request);
                if (!$receipt || !hash_equals($receipt['fingerprint'], $fingerprint)) {
                    $event->setResponse(self::error('idempotency_key_reused', 409));
                    return;
                }
                if ((int) $receipt['status_code'] === 409 && $receipt['conflict_id'] !== null) {
                    $event->setResponse(self::error('stale_revision', 409, ['revision' => (int) $receipt['revision'],
                        'conflictId' => (int) $receipt['conflict_id']]));
                    return;
                }
                $status = (int) $receipt['status_code'];
                $event->setResponse($status >= 400
                    ? self::error($receipt['outcome'] ?? 'operation_rejected', $status)
                    : self::receipt($status, (int) $receipt['entity_id'], (int) $receipt['revision'], true));
                return;
            }

            if ($id === null) {
                $connection->beginTransaction();
                return;
            }
            $entity = $this->em->find($class, $id);
            if ($entity === null || !$this->access->canAccess($user, $entity)
                || (in_array($class, [Service::class, LocationService::class], true)
                    && $user->getTypeUser() !== 'CONCIERGE')) {
                $this->reject($request, 404, 'target_unavailable');
                $event->setResponse(self::error('target_unavailable', 404));
                return;
            }
            $this->em->refresh($entity, LockMode::PESSIMISTIC_WRITE);
            if (!$this->access->canAccess($user, $entity)) {
                $this->reject($request, 404, 'target_unavailable');
                $event->setResponse(self::error('target_unavailable', 404));
                return;
            }
            if ($entity->getRevision() !== (int) $version) {
                if ($resolution !== null) {
                    $this->reject($request, 409);
                    $event->setResponse(self::error('stale_revision', 409, ['revision' => $entity->getRevision()]));
                    return;
                }
                $conflict = $this->conflicts->record($scope, $route[1], $entity, (int) $version, $request);
                $connection->executeStatement(
                    'UPDATE offline_receipt SET status_code = 409, entity_id = ?, revision = ?, conflict_id = ?
                    WHERE agency_id = ? AND actor_id = ? AND operation_id = ?',
                    [$id, $entity->getRevision(), $conflict, ...$scope],
                );
                $connection->commit();
                $request->attributes->remove(self::TRANSACTION);
                $event->setResponse(self::error('stale_revision', 409, [
                    'revision' => $entity->getRevision(), 'conflictId' => $conflict,
                ]));
                return;
            }
            $connection->beginTransaction();
            if ($resolution !== null && !$this->conflicts->claimResolution($user, (int) $resolution, $request)) {
                $this->reject($request, 409);
                $event->setResponse(self::error('conflict_unavailable', 409));
            }
        } catch (RetryableException) {
            $this->rollback($request);
            $event->setResponse(self::error('retry_transaction', 503));
        } catch (\Throwable $error) {
            $this->rollback($request);
            throw $error;
        }
    }

    public function classify(ExceptionEvent $event): void
    {
        if ($event->isMainRequest() && $event->getThrowable() instanceof RentalOverlap
            && $event->getRequest()->attributes->has(self::TRANSACTION)) {
            $event->setResponse(self::error('rental_overlap', 409));
        }
    }

    public function finish(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $transaction = $request->attributes->get(self::TRANSACTION);
        if ($transaction === null) {
            return;
        }

        $response = $event->getResponse();
        if (!$response->isSuccessful()) {
            if (in_array($response->getStatusCode(), [400, 403, 404, 405, 409, 412, 415, 422], true)) {
                $data = json_decode((string) $response->getContent(), true);
                $code = $data['code'] ?? null;
                $outcome = in_array($code, ['rental_overlap', 'owner_email_unavailable', 'invalid_owner'], true) ? $code : null;
                $this->reject($request, $response->getStatusCode(), $outcome);
            } else {
                $this->rollback($request);
            }
            return;
        }

        [$level, $scope, $targetId, $resolution] = $transaction;
        $connection = $this->em->getConnection();
        try {
            $status = $response->getStatusCode();
            $data = $status === 204 ? [] : json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $id = $data['id'] ?? $targetId;
            $revision = $data['revision'] ?? null;
            if ($connection->getTransactionNestingLevel() !== $level + 2
                || !is_int($id) || $id <= 0
                || ($status !== 204 && (!is_int($revision) || $revision <= 0))) {
                throw new \LogicException('The offline receipt is missing its result.');
            }
            $connection->commit();
            $connection->executeStatement(
                'UPDATE offline_receipt SET status_code = ?, entity_id = ?, revision = ?
                WHERE agency_id = ? AND actor_id = ? AND operation_id = ?',
                [$status, $id, $revision, ...$scope],
            );
            if ($resolution !== null && $revision !== null) {
                $this->conflicts->recordResolutionRevision($resolution, $revision);
            }
            $connection->commit();
            $request->attributes->remove(self::TRANSACTION);
            $receipt = self::receipt($status, $id, $revision ?? 0, false);
            $response->setContent($receipt->getContent());
            $response->headers->remove('Content-Length');
            $response->headers->set('Cache-Control', 'no-store');
            $response->headers->set('Idempotency-Replayed', 'false');
        } catch (\Throwable $error) {
            $this->rollback($request);
            throw $error;
        }
    }

    public function cancel(FinishRequestEvent $event): void
    {
        $this->rollback($event->getRequest());
    }

    private function reject(Request $request, int $status, ?string $outcome = null): void
    {
        [$level, $scope] = $request->attributes->get(self::TRANSACTION);
        $connection = $this->em->getConnection();
        // Undo all business effects and resolution claims before retaining the scoped key.
        while ($connection->getTransactionNestingLevel() > $level + 1) {
            $connection->rollBack();
        }
        $connection->executeStatement(
            'UPDATE offline_receipt SET status_code = ?, outcome = ? WHERE agency_id = ? AND actor_id = ? AND operation_id = ?',
            [$status, $outcome, ...$scope],
        );
        $connection->commit();
        $request->attributes->remove(self::TRANSACTION);
    }

    private function rollback(Request $request): void
    {
        $transaction = $request->attributes->remove(self::TRANSACTION);
        if ($transaction === null) {
            return;
        }
        $connection = $this->em->getConnection();
        while ($connection->getTransactionNestingLevel() > $transaction[0]) {
            $connection->rollBack();
        }
    }

    private static function receipt(int $status, int $id, int $revision, bool $replayed): Response
    {
        $headers = ['Cache-Control' => 'no-store', 'Idempotency-Replayed' => $replayed ? 'true' : 'false'];

        return $status === 204
            ? new Response(null, 204, $headers)
            : new JsonResponse(['id' => $id, 'revision' => $revision], $status, $headers);
    }

    private static function error(string $code, int $status, array $fields = []): Response
    {
        return new JsonResponse(['code' => $code, ...$fields], $status, ['Cache-Control' => 'no-store']);
    }
}

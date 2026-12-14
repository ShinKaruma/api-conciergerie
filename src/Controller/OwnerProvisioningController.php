<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Proprietaire;
use App\Entity\User;
use App\Service\AccountActions;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class OwnerProvisioningController extends AbstractController
{
    #[Route('/api/proprietaires', name: 'api_owner_precreate', methods: ['POST'])]
    public function precreate(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $actor = $this->concierge();
        $data = json_decode($request->getContent(), true);
        $nom = self::field($data['nom'] ?? null, 255);
        $prenom = self::field($data['prenom'] ?? null, 255);
        $email = self::field($data['email'] ?? null, 180);
        $telephone = self::field($data['telephone'] ?? '', 255);
        if (!$nom || !$prenom || !$email || strlen($email) > 180
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || $telephone === null) {
            return self::reply(['code' => 'invalid_owner'], 422);
        }

        $agency = $actor->getConciergerie();
        $email = strtolower($email);
        try {
            $owner = $em->wrapInTransaction(function () use ($em, $agency, $nom, $prenom, $email, $telephone): ?Proprietaire {
                $em->refresh($agency, LockMode::PESSIMISTIC_WRITE);
                if ($agency->commercialState === 'SUSPENDED') {
                    throw $this->createAccessDeniedException();
                }
                $alreadyUsed = $em->createQuery('SELECT u.id FROM '.User::class.' u WHERE LOWER(u.email) = :email')
                    ->setParameter('email', $email)->setMaxResults(1)->getOneOrNullResult();
                if ($alreadyUsed !== null) {
                    return null;
                }
                $user = (new User())->setConciergerie($agency)->setType('PROPRIETAIRE')->setRoles(['ROLE_USER'])
                    ->setNom($nom)->setPrenom($prenom)->setEmail($email)->setTelephone($telephone)
                    ->setPassword('!');
                $user->emailVerified = false;
                $user->activationPending = true;
                $owner = (new Proprietaire())->setUser($user)->setCouleur('#6750A4');
                $em->persist($user);
                $em->persist($owner);

                return $owner;
            });
        } catch (UniqueConstraintViolationException) {
            // The email uniqueness constraint also arbitrates races between different agencies and registration.
            $owner = null;
        }
        if ($owner === null) {
            return self::reply(['code' => 'owner_email_unavailable'], 409);
        }

        return self::reply(['id' => $owner->getId(), 'revision' => 1], 201);
    }

    #[Route('/api/proprietaires/{id}/invitation', name: 'api_owner_invite', requirements: ['id' => '[1-9]\d{0,9}'], methods: ['POST'])]
    public function invite(int $id, EntityManagerInterface $em, AccountActions $accounts,
                           #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $actor = $this->concierge();
        if (!$actor->ownerInvitationsAllowed) {
            throw $this->createAccessDeniedException();
        }
        $limits = $limiter->create('invite:actor:'.$actor->getId())->consume();
        if (!$limits->isAccepted()) {
            return self::reply(['code' => 'try_later'], 429, ['Retry-After' => (string) max(1, $limits->getRetryAfter()->getTimestamp() - time())]);
        }

        $owner = $em->createQuery('SELECT u FROM '.User::class.' u JOIN u.proprietaire p
            WHERE p.id = :id AND u.conciergerie = :agency AND u.activationPending = true AND u.emailVerified = false')
            ->setParameters(['id' => $id, 'agency' => $actor->getConciergerie()])->getOneOrNullResult();
        if (!$owner instanceof User) {
            return self::reply(['code' => 'target_unavailable'], 404);
        }
        $limit = $limiter->create('activate:address:'.hash('sha256', $owner->getEmail()))->consume();
        if (!$limit->isAccepted()) {
            return self::reply(['code' => 'try_later'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        $accounts->issue($owner, 'activate');

        return self::reply(['accepted' => true], 202);
    }

    private function concierge(): User
    {
        $actor = $this->getUser();
        if (!$actor instanceof User || !$actor->emailVerified || !$actor->getConciergerie()
            || $actor->getTypeUser() !== 'CONCIERGE' || !$actor->getConcierge()) {
            throw $this->createAccessDeniedException();
        }

        return $actor;
    }

    private static function field(mixed $value, int $maxLength): ?string
    {
        return is_string($value) && mb_strlen(trim($value)) <= $maxLength ? trim($value) : null;
    }

    private static function reply(array $data, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store', ...$headers]);
    }
}

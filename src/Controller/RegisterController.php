<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Concierge;
use App\Entity\Proprietaire;
use App\Entity\User;
use App\Repository\ConciergerieRepository;
use App\Service\AccountActions;
use App\Service\AgencyCapacity;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegisterController
{
    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function register(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $passwordHasher,
                             ConciergerieRepository $agencies, AgencyCapacity $capacity, AccountActions $accounts,
                             #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $rate = $limiter->create('register:'.($request->getClientIp() ?? 'unknown'))->consume();
        if (!$rate->isAccepted()) {
            return new JsonResponse(['error' => 'try_later'], 429, [
                'Retry-After' => (string) max(1, $rate->getRetryAfter()->getTimestamp() - time()),
                'Cache-Control' => 'no-store',
            ]);
        }
        foreach (['email','password','nom','prenom','telephone','codeSynchro'] as $field) {
            if (!is_string($data[$field] ?? null) || trim($data[$field]) === '' || strlen($data[$field]) > 255) {
                return new JsonResponse(['error' => 'invalid_registration'], 422);
            }
        }
        $email = strtolower(trim($data['email']));
        $code = trim($data['codeSynchro']);
        $owner = isset($data['couleur']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180 || !AccountActions::validPassword($data['password'])
            || strlen($code) > 40 || ($owner && (!is_string($data['couleur']) || !preg_match('/^#[a-fA-F0-9]{6}$/D', $data['couleur'])))) {
            return new JsonResponse(['error' => 'invalid_registration'], 422);
        }
        $agency = $agencies->findOneBy(['codeSynchro' => $code]);
        if (!$agency) return new JsonResponse(['error' => 'registration_unavailable'], 404);
        try {
            $result = $em->wrapInTransaction(function () use ($em, $agency, $code, $owner, $capacity, $accounts, $email, $data, $passwordHasher): User|string|null {
                $em->refresh($agency, LockMode::PESSIMISTIC_WRITE);
                if ($agency->getCodeSynchro() !== $code || !$agency->acceptingRegistrations || $agency->commercialState === 'SUSPENDED') {
                    return 'registration_unavailable';
                }
                if (!$owner && !$capacity->hasPlace($agency)) return 'concierge_quota_reached';
                if ($accounts->findEmail($email)) return null;

                $user = (new User())->setEmail($email)->setNom(trim($data['nom']))->setPrenom(trim($data['prenom']))
                    ->setTelephone(trim($data['telephone']))->setRoles(['ROLE_USER'])->setConciergerie($agency)
                    ->setType($owner ? 'PROPRIETAIRE' : 'CONCIERGE');
                $user->setPassword($passwordHasher->hashPassword($user, $data['password']));
                $user->emailVerified = false;
                $user->registrationUntil = new \DateTimeImmutable('+24 hours');
                $em->persist($user);
                $em->persist($owner
                    ? (new Proprietaire())->setUser($user)->setCouleur(strtoupper($data['couleur']))
                    : (new Concierge())->setUser($user));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            $result = null;
        }
        if (is_string($result)) return new JsonResponse(['error' => $result], $result === 'concierge_quota_reached' ? 409 : 404);
        if ($result instanceof User) $accounts->issue($result, 'verify');

        return new JsonResponse(['success' => true, 'verificationRequired' => true], 201);
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AccountTicket;
use App\Entity\RefreshToken;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AccountActions
{
    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TransactionalEmail $mailer,
        private AgencyCapacity $capacity,
        private UserPasswordHasherInterface $hasher,
        #[Autowire('%env(CONCIERWAY_PUBLIC_URL)%')] private string $siteUrl,
    ) {}

    public function findEmail(string $email): ?User
    {
        $rows = $this->em->createQuery('SELECT u FROM '.User::class.' u WHERE LOWER(u.email) = :email')
            ->setParameter('email', strtolower(trim($email)))->setMaxResults(2)->getResult();

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function issue(User $user, string $purpose, ?string $next = null): void
    {
        $token = bin2hex(random_bytes(32));
        $address = $next ?? $user->getEmail();
        $ticket = new AccountTicket($token, $user, $purpose, $address, $user->getEmail(),
            $this->credentialDigest($user), new \DateTimeImmutable(in_array($purpose, ['reset', 'activate'], true) ? '+30 minutes' : '+24 hours'));
        $this->em->persist($ticket);
        $this->em->flush();
        $url = rtrim($this->siteUrl, '/').$this->urls->generate('site_account_action', ['token' => $token]);
        $subject = match ($purpose) {
            'reset' => 'Réinitialiser votre mot de passe Concierway',
            'activate' => 'Activer votre compte propriétaire Concierway',
            'change' => 'Confirmer votre nouvelle adresse Concierway',
            default => 'Confirmer votre adresse Concierway',
        };
        $this->mailer->send($address, $subject, "Ouvrez ce lien puis confirmez l’action demandée.\n\n".$url);
        if ($purpose === 'change') {
            $this->mailer->send($user->getEmail(), 'Demande de changement d’adresse Concierway',
                'Un changement a été demandé. Votre adresse reste active tant que la nouvelle adresse n’est pas confirmée.');
        }
    }

    public function ticket(string $token): ?AccountTicket
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $ticket = $this->em->find(AccountTicket::class, hash('sha256', $token));

        return $ticket && $this->isValid($ticket) ? $ticket : null;
    }

    public function consume(string $token, ?string $password): string
    {
        $ticket = $this->ticket($token);
        if (!$ticket) return 'invalid';
        if (in_array($ticket->purpose, ['reset', 'activate'], true) && !self::validPassword($password)) return 'password';
        $user = $ticket->account;
        $agency = $user->getConciergerie();
        try {
            return $this->em->wrapInTransaction(function () use ($ticket, $user, $agency, $password): string {
                if ($agency) $this->em->refresh($agency, LockMode::PESSIMISTIC_WRITE);
                $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($user);
                $this->em->lock($ticket, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($ticket);
                if (!$this->isValid($ticket)) return 'invalid';
                if ($ticket->purpose === 'activate') {
                    if (!$agency || $agency->commercialState === 'SUSPENDED') return 'capacity';
                    $user->setPassword($this->hasher->hashPassword($user, $password));
                    $user->activationPending = false;
                    $user->emailVerified = true;
                    $user->registrationUntil = null;
                } elseif ($ticket->purpose === 'verify') {
                    if (!$agency || $agency->commercialState === 'SUSPENDED'
                        || ($user->getTypeUser() === 'CONCIERGE' && !$this->capacity->hasPlace($agency, $user->getId()))) {
                        return 'capacity';
                    }
                    $user->emailVerified = true;
                    $user->registrationUntil = null;
                } elseif ($ticket->purpose === 'reset') {
                    $user->setPassword($this->hasher->hashPassword($user, $password));
                    $this->em->createQuery('DELETE FROM '.RefreshToken::class.' t WHERE t.username LIKE :identifier')
                        ->setParameter('identifier', $user->getId().':%')->execute();
                } else {
                    if ($this->findEmail($ticket->address) !== null) return 'invalid';
                    $user->setEmail($ticket->address);
                }
                $ticket->usedAt = new \DateTimeImmutable();

                return 'done';
            });
        } catch (UniqueConstraintViolationException) {
            return 'invalid';
        }
    }

    private function isValid(AccountTicket $ticket): bool
    {
        return $ticket->usedAt === null && $ticket->expiresAt > new \DateTimeImmutable()
            && $ticket->previousAddress === $ticket->account->getEmail()
            && hash_equals($ticket->credentialDigest, $this->credentialDigest($ticket->account))
            && match ($ticket->purpose) {
                'activate' => $ticket->account->activationPending && !$ticket->account->emailVerified,
                'verify' => !$ticket->account->activationPending && !$ticket->account->emailVerified,
                'reset', 'change' => !$ticket->account->activationPending && $ticket->account->emailVerified,
                default => false,
            };
    }

    private function credentialDigest(User $user): string
    {
        return hash('sha256', $user->getPassword());
    }

    public static function validPassword(?string $password): bool
    {
        return $password !== null && mb_strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
    }
}

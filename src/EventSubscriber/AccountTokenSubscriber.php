<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Repository\UserRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class AccountTokenSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly UserRepository $users,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::JWT_CREATED => 'onCreated',
            Events::JWT_DECODED => 'onDecoded',
        ];
    }

    public function onCreated(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $event->setData($event->getData() + ['credentials' => $this->fingerprint($user)]);
        }
    }

    public function onDecoded(JWTDecodedEvent $event): void
    {
        $payload = $event->getPayload();
        $id = $payload['id'] ?? null;
        $credentials = $payload['credentials'] ?? null;
        $user = is_int($id) && $id > 0 && is_string($credentials) ? $this->users->find($id) : null;
        if ($user === null || !$user->emailVerified || $user->getConciergerie()?->commercialState === 'SUSPENDED' || !hash_equals($this->fingerprint($user), $credentials)) {
            $event->markAsInvalid();
        }
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->getPassword(), $this->secret);
    }
}

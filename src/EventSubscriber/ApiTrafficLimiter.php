<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Gesdinet\JWTRefreshTokenBundle\Request\Extractor\ExtractorInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class ApiTrafficLimiter implements EventSubscriberInterface
{
    private const LOGIN_KEY = '_concierway_login_limit_key';

    public function __construct(
        private readonly Security $security,
        #[Autowire(service: 'gesdinet.jwtrefreshtoken.request.extractor.chain')] private readonly ExtractorInterface $refreshTokens,
        #[Autowire(service: 'limiter.api_user')] private readonly RateLimiterFactoryInterface $user,
        #[Autowire(service: 'limiter.api_agency')] private readonly RateLimiterFactoryInterface $agency,
        #[Autowire(service: 'limiter.api_login_pair')] private readonly RateLimiterFactoryInterface $loginPair,
        #[Autowire(service: 'limiter.api_login_ip')] private readonly RateLimiterFactoryInterface $loginIp,
        #[Autowire(service: 'limiter.api_refresh_session')] private readonly RateLimiterFactoryInterface $refreshSession,
        #[Autowire(service: 'limiter.api_refresh_ip')] private readonly RateLimiterFactoryInterface $refreshIp,
        #[Autowire(service: 'limiter.public_account')] private readonly RateLimiterFactoryInterface $publicAccount,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [['protectEntryPoints', 10], ['protectBusiness', 7]],
            KernelEvents::RESPONSE => 'resetSuccessfulLogin',
        ];
    }

    public function protectEntryPoints(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        $ip = $request->getClientIp() ?? 'unknown';
        if ($path === '/api/login_check' && $request->isMethod('POST')) {
            if (!$this->allow($event, $this->loginIp, $this->fingerprint($ip)) || !$this->allowAuthBody($event)) return;

            // Match the exact JSON identifier used by Symfony's json_login.
            $email = $this->jsonField($request, 'email');
            if ($email === null || strlen($email) > 180) return;

            $key = $this->fingerprint($ip."\0".strtolower(trim($email)));
            if ($this->allow($event, $this->loginPair, $key)) {
                $request->attributes->set(self::LOGIN_KEY, $key);
            }
        } elseif ($path === '/api/token/refresh' && $request->isMethod('POST')) {
            if (!$this->allow($event, $this->refreshIp, $this->fingerprint($ip)) || !$this->allowAuthBody($event)) return;
            try {
                $refresh = $this->refreshTokens->getRefreshToken($request, 'refreshToken');
            } catch (\TypeError) {
                $event->setResponse(new JsonResponse(['code' => 'invalid_auth_request'], 400, ['Cache-Control' => 'no-store']));
                return;
            }
            if ($refresh !== null && $refresh !== '' && strlen($refresh) <= 256) {
                // Gesdinet reuses this refresh credential for the lifetime of the session.
                $this->allow($event, $this->refreshSession, $this->fingerprint($refresh));
            }
        } elseif (preg_match('~^/compte/action/[a-f0-9]{64}$~D', $path)) {
            $this->allow($event, $this->publicAccount, 'account-action:'.$this->fingerprint($ip));
        }
    }

    public function protectBusiness(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/') || $request->isMethod('OPTIONS')
            || in_array($path, ['/api/login_check', '/api/token/refresh'], true)) return;

        $account = $this->security->getUser();
        if (!$account instanceof User || !$account->getId()) return;

        if (!$this->allow($event, $this->user, (string) $account->getId())) return;
        $agencyId = $account->getConciergerie()?->getId();
        if ($agencyId !== null) {
            $this->allow($event, $this->agency, (string) $agencyId);
        }
    }

    public function resetSuccessfulLogin(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && $event->getResponse()->isSuccessful()) {
            $key = $event->getRequest()->attributes->get(self::LOGIN_KEY);
            if (is_string($key)) $this->loginPair->create($key)->reset();
        }
    }

    private function allow(RequestEvent $event, RateLimiterFactoryInterface $factory, string $key): bool
    {
        $limit = $factory->create($key)->consume();
        if ($limit->isAccepted()) return true;

        $delay = max(1, $limit->getRetryAfter()->getTimestamp() - time());
        $event->setResponse(new JsonResponse(['code' => 'rate_limited'], 429, [
            'Retry-After' => (string) $delay,
            'Cache-Control' => 'no-store',
        ]));

        return false;
    }

    private function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, $this->secret);
    }

    private function allowAuthBody(RequestEvent $event): bool
    {
        if (strlen($event->getRequest()->getContent()) <= 8192) return true;
        $event->setResponse(new JsonResponse(['code' => 'invalid_auth_request'], 413, ['Cache-Control' => 'no-store']));

        return false;
    }

    private function jsonField(Request $request, string $field): ?string
    {
        $data = json_decode($request->getContent(), true);

        return is_string($data[$field] ?? null) ? $data[$field] : null;
    }
}

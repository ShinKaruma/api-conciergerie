<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AccountActions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class AccountLinkController extends AbstractController
{
    public function __construct(private readonly AccountActions $accounts) {}
    #[Route('/api/account-links/{purpose}', name: 'api_account_link', requirements: ['purpose' => 'verify|reset|activate'], methods: ['POST'])]
    public function sendApi(string $purpose, Request $request,
                            #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $email = is_string($data['email'] ?? null) ? $data['email'] : '';
        // Issue the ticket and send mail after the uniform public response has been sent.
        $this->queueLink($email, $purpose, $request, $limiter);

        return new JsonResponse(['accepted' => true], 202, ['Cache-Control' => 'no-store']);
    }

    #[Route('/compte/lien/{purpose}', name: 'site_account_link', requirements: ['purpose' => 'verify|reset|activate'], methods: ['GET','POST'])]
    public function requestLink(string $purpose, Request $request,
                                #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): Response
    {
        if (!$request->isMethod('POST')) return $this->render('site/account-link.html.twig', ['purpose' => $purpose, 'sent' => false]);
        if (!$this->isCsrfTokenValid('account-link:'.$purpose, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $this->queueLink($request->request->getString('email'), $purpose, $request, $limiter);

        return $this->render('site/account-link.html.twig', ['purpose' => $purpose, 'sent' => true]);
    }

    #[Route('/compte/action/{token}', name: 'site_account_action', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET','POST'])]
    public function action(string $token, Request $request): Response
    {
        $result = null;
        $ticket = $this->accounts->ticket($token);
        if ($request->isMethod('POST') && $ticket) {
            if (!$this->isCsrfTokenValid('account-action', $request->request->getString('_token'))) throw $this->createAccessDeniedException();
            $password = $request->request->getString('password');
            $result = in_array($ticket->purpose, ['reset', 'activate'], true) && $password !== $request->request->getString('confirm')
                ? 'password' : $this->accounts->consume($token, $password);
        }

        return $this->render('site/account-action.html.twig', ['purpose' => $ticket?->purpose, 'result' => $result],
            new Response(headers: ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']));
    }

    private function queueLink(string $address, string $purpose, Request $request, RateLimiterFactoryInterface $limiter): void
    {
        $address = strtolower(trim($address));
        if (strlen($address) > 180 || !filter_var($address, FILTER_VALIDATE_EMAIL)) return;
        $addressLimit = ($purpose === 'activate' ? 'activate:address:' : 'mail:').hash('sha256', $address);
        if (!$limiter->create('request:'.($request->getClientIp() ?? 'unknown'))->consume()->isAccepted()
            || !$limiter->create($addressLimit)->consume()->isAccepted()) return;

        $request->attributes->set('_concierway_account_link', [$address, $purpose]);
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function sendQueuedLink(TerminateEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $link = $attributes->get('_concierway_account_link');
        if ($link === null) return;
        $attributes->remove('_concierway_account_link');

        [$address, $purpose] = $link;
        $accounts = $this->accounts;
        $user = $accounts->findEmail($address);
        if ($user === null) return;

        $eligible = match ($purpose) {
            'activate' => $user->activationPending && !$user->emailVerified
                && $user->getConciergerie()?->commercialState !== 'SUSPENDED',
            'verify' => !$user->activationPending && !$user->emailVerified,
            'reset' => !$user->activationPending && $user->emailVerified,
            default => false,
        };
        if ($eligible) $accounts->issue($user, $purpose);
    }
}

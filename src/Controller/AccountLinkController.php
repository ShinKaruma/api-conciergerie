<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AccountActions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class AccountLinkController extends AbstractController
{
    #[Route('/api/account-links/{purpose}', name: 'api_account_link', requirements: ['purpose' => 'verify|reset'], methods: ['POST'])]
    public function sendApi(string $purpose, Request $request, AccountActions $accounts,
                            #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $email = is_string($data['email'] ?? null) ? $data['email'] : '';
        $this->send($email, $purpose, $request, $accounts, $limiter);

        return new JsonResponse(['accepted' => true], 202);
    }

    #[Route('/compte/lien/{purpose}', name: 'site_account_link', requirements: ['purpose' => 'verify|reset'], methods: ['GET','POST'])]
    public function requestLink(string $purpose, Request $request, AccountActions $accounts,
                                #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter): Response
    {
        if (!$request->isMethod('POST')) return $this->render('site/account-link.html.twig', ['purpose' => $purpose, 'sent' => false]);
        if (!$this->isCsrfTokenValid('account-link:'.$purpose, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $this->send($request->request->getString('email'), $purpose, $request, $accounts, $limiter);

        return $this->render('site/account-link.html.twig', ['purpose' => $purpose, 'sent' => true]);
    }

    #[Route('/compte/action/{token}', name: 'site_account_action', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET','POST'])]
    public function action(string $token, Request $request, AccountActions $accounts): Response
    {
        $result = null;
        $ticket = $accounts->ticket($token);
        if ($request->isMethod('POST') && $ticket) {
            if (!$this->isCsrfTokenValid('account-action', $request->request->getString('_token'))) throw $this->createAccessDeniedException();
            $password = $request->request->getString('password');
            $result = $ticket->purpose === 'reset' && $password !== $request->request->getString('confirm')
                ? 'password' : $accounts->consume($token, $password);
        }

        return $this->render('site/account-action.html.twig', ['purpose' => $ticket?->purpose, 'result' => $result],
            new Response(headers: ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']));
    }

    private function send(string $address, string $purpose, Request $request, AccountActions $accounts, RateLimiterFactoryInterface $limiter): void
    {
        $address = strtolower(trim($address));
        if (strlen($address) > 180 || !filter_var($address, FILTER_VALIDATE_EMAIL)) return;
        if (!$limiter->create('request:'.($request->getClientIp() ?? 'unknown'))->consume()->isAccepted()
            || !$limiter->create('mail:'.hash('sha256', $address))->consume()->isAccepted()) return;
        $user = $accounts->findEmail($address);
        if ($user && (($purpose === 'verify' && !$user->emailVerified) || ($purpose === 'reset' && $user->emailVerified))) {
            $accounts->issue($user, $purpose);
        }
    }
}

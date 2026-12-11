<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AccessRequest;
use App\Service\TransactionalEmail;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PublicSiteController extends AbstractController
{
    #[Route('/', name: 'site_home', methods: ['GET'])]
    public function home(): Response { return $this->render('site/home.html.twig'); }

    #[Route('/fonctionnalites', name: 'site_features', methods: ['GET'])]
    public function features(): Response { return $this->render('site/features.html.twig'); }

    #[Route('/application', name: 'site_gallery', methods: ['GET'])]
    public function gallery(): Response
    {
        return $this->render('site/gallery.html.twig', ['screens' => [
            'accueil' => 'Accueil', 'planning' => 'Planning', 'calendrier' => 'Calendrier',
            'appartements' => 'Appartements', 'location' => 'Une location et ses prestations',
            'synchronisation' => 'Synchronisation', 'conflits' => 'Conflits',
        ]]);
    }

    #[Route('/tarification', name: 'site_pricing', methods: ['GET'])]
    public function pricing(): Response { return $this->render('site/pricing.html.twig'); }

    #[Route('/informations/{topic}', name: 'site_legal', requirements: ['topic' => 'mentions-legales|confidentialite|donnees|conditions-utilisation|conditions-commerciales'], methods: ['GET'])]
    public function legal(string $topic): Response
    {
        return $this->render('site/legal.html.twig', ['topic' => $topic], new Response(headers: ['X-Robots-Tag' => 'noindex']));
    }

    #[Route('/contact', name: 'site_access', methods: ['GET','POST'])]
    public function contact(Request $request, EntityManagerInterface $em, TransactionalEmail $email,
                            #[Autowire(service: 'limiter.public_contact')] RateLimiterFactoryInterface $limiter): Response
    {
        $error = null;
        $status = 200;
        $values = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('access-request', $request->request->getString('_token'))) {
                return $this->render('site/contact.html.twig', ['error' => 'Le formulaire a expiré. Réessayez.', 'values' => []],
                    new Response(status: 403));
            }
            if (!$limiter->create($request->getClientIp() ?? 'anonymous')->consume()->isAccepted()) {
                return $this->render('site/contact.html.twig', ['error' => 'Veuillez réessayer plus tard.', 'values' => []],
                    new Response(status: 429));
            }
            foreach (['contact', 'email', 'agency', 'staff', 'apartments', 'message'] as $name) {
                $values[$name] = trim($request->request->getString($name));
            }
            if ($request->request->getString('website') !== '') {
                return $this->redirectToRoute('site_access_sent', status: 303);
            }
            if ($values['contact'] === '' || mb_strlen($values['contact']) > 160 || $values['agency'] === ''
                || mb_strlen($values['agency']) > 160 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)
                || strlen($values['email']) > 180 || mb_strlen($values['message']) > 2000
                || !preg_match('/^\d{1,5}$/D', $values['staff']) || !preg_match('/^\d{1,5}$/D', $values['apartments'])) {
                $error = 'Vérifiez les champs obligatoires et les nombres renseignés.';
                $status = 422;
            } else {
                $em->persist(new AccessRequest($values['contact'], $values['email'], $values['agency'],
                    (int) $values['staff'], (int) $values['apartments'], $values['message']));
                $em->flush();
                $email->notifyAccessRequest();

                return $this->redirectToRoute('site_access_sent', status: 303);
            }
        }

        return $this->render('site/contact.html.twig', compact('error', 'values'), new Response(status: $status));
    }

    #[Route('/contact/recu', name: 'site_access_sent', methods: ['GET'])]
    public function received(): Response { return $this->render('site/received.html.twig'); }
}

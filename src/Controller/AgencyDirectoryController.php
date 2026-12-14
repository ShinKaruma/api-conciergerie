<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Concierge;
use App\Entity\Proprietaire;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class AgencyDirectoryController extends AbstractController
{
    private const PAGE_SIZE = 100;

    #[Route('/api/conciergerie/me', name: 'api_current_agency', methods: ['GET'])]
    public function agency(): JsonResponse
    {
        $user = $this->account();
        $agency = $user->getConciergerie();

        return $this->json([
            'id' => $agency->getId(),
            'nom' => $agency->getNom(),
            'email' => $agency->professionalEmail,
            'telephone' => $agency->professionalPhone,
            'compte' => [
                'id' => $user->getId(), 'nom' => $user->getNom(), 'prenom' => $user->getPrenom(),
                'type' => $user->getTypeUser(),
                'peutInviter' => $user->getTypeUser() === 'CONCIERGE' && $user->ownerInvitationsAllowed,
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/conciergerie/me/contacts', name: 'api_current_agency_contacts', methods: ['GET'])]
    public function contacts(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->account();
        $page = $request->query->getInt('page', 1);
        if ($page < 1 || $page > intdiv(2147483647, self::PAGE_SIZE)) {
            return $this->json(['code' => 'invalid_page'], 400, ['Cache-Control' => 'no-store']);
        }
        $staffView = $user->getTypeUser() === 'CONCIERGE';
        $offset = ($page - 1) * self::PAGE_SIZE;
        $staff = $em->createQuery('SELECT c.id, u.nom, u.prenom, u.professionalEmail AS email,
            u.professionalPhone AS telephone, u.emailVerified AS verified
            FROM '.Concierge::class.' c JOIN c.user u WHERE u.conciergerie = :agency'
            .($staffView ? '' : ' AND u.emailVerified = true').' ORDER BY c.id')
            ->setParameter('agency', $user->getConciergerie())->setFirstResult($offset)
            ->setMaxResults(self::PAGE_SIZE + 1)->getArrayResult();
        $owners = $staffView
            ? $em->createQuery('SELECT p.id, u.nom, u.prenom, u.email, u.telephone, u.emailVerified AS verified,
                u.activationPending AS activable, COUNT(a.id) AS nombreAppartements
                FROM '.Proprietaire::class.' p JOIN p.user u LEFT JOIN p.appartements a
                WHERE u.conciergerie = :agency
                GROUP BY p.id, u.nom, u.prenom, u.email, u.telephone, u.emailVerified, u.activationPending ORDER BY p.id')
                ->setParameter('agency', $user->getConciergerie())->setFirstResult($offset)
                ->setMaxResults(self::PAGE_SIZE + 1)->getArrayResult()
            : [];

        return $this->json([
            'concierges' => array_map(self::contact(...), array_slice($staff, 0, self::PAGE_SIZE)),
            'proprietaires' => array_map(self::contact(...), array_slice($owners, 0, self::PAGE_SIZE)),
            'hasMore' => count($staff) > self::PAGE_SIZE || count($owners) > self::PAGE_SIZE,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    private function account(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->emailVerified || !$user->getConciergerie()
            || !in_array($user->getTypeUser(), ['CONCIERGE', 'PROPRIETAIRE'], true)) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private static function contact(array $row): array
    {
        $contact = [
            'id' => (int) $row['id'], 'nom' => $row['nom'], 'prenom' => $row['prenom'],
            'email' => $row['email'] ?: null, 'telephone' => $row['telephone'] ?: null,
            'statut' => $row['verified'] ? 'ACTIVE' : 'PENDING',
        ];
        if (array_key_exists('nombreAppartements', $row)) {
            $contact['nombreAppartements'] = (int) $row['nombreAppartements'];
            $contact['activable'] = (bool) $row['activable'];
        }

        return $contact;
    }
}

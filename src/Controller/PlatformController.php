<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ProfessionalContact;
use App\Entity\AccessRequest;
use App\Entity\Conciergerie;
use App\Entity\CommercialEvent;
use App\Entity\PlatformAdmin;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

#[Route('/admin')]
final class PlatformController extends AbstractController
{
    #[Route('/login', name: 'platform_login', methods: ['GET','POST'])]
    public function login(AuthenticationUtils $auth): Response
    {
        if ($this->isGranted('ROLE_PLATFORM_ADMIN')) return $this->redirectToRoute('platform_dashboard');

        return $this->render('platform/login.html.twig', ['failed' => $auth->getLastAuthenticationError() !== null]);
    }

    #[Route('/logout', name: 'platform_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The security firewall handles logout.');
    }

    #[Route('', name: 'platform_dashboard', methods: ['GET'])]
    public function dashboard(EntityManagerInterface $em): Response
    {
        $db = $em->getConnection();
        $statistics = [
            'Conciergeries' => 'SELECT COUNT(*) FROM conciergerie',
            'Actives' => "SELECT COUNT(*) FROM conciergerie WHERE commercial_state = 'ACTIVE'",
            'Essais en cours' => "SELECT COUNT(*) FROM conciergerie WHERE plan = 'TRIAL' AND commercial_state <> 'SUSPENDED' AND trial_ends_on >= CURRENT_DATE",
            'Suspendues' => "SELECT COUNT(*) FROM conciergerie WHERE commercial_state = 'SUSPENDED'",
            'Partenaires fondateurs' => "SELECT COUNT(*) FROM conciergerie WHERE plan = 'FOUNDER'",
            'Concierges' => "SELECT COUNT(*) FROM \"user\" WHERE type_user = 'CONCIERGE'",
            'Propriétaires' => "SELECT COUNT(*) FROM \"user\" WHERE type_user = 'PROPRIETAIRE'",
            'Appartements' => 'SELECT COUNT(*) FROM appartement',
            'Locations' => 'SELECT COUNT(*) FROM location',
            'Demandes à traiter' => "SELECT COUNT(*) FROM access_request WHERE state IN ('NEW','REVIEW')",
        ];
        foreach ($statistics as $label => $sql) $statistics[$label] = (int) $db->fetchOne($sql);
        $contractual = $db->fetchOne("SELECT COALESCE(SUM(monthly_cents),0) FROM conciergerie WHERE plan = 'STANDARD' AND commercial_state <> 'SUSPENDED'");
        $received = $db->fetchOne("SELECT SUM(received_cents) FROM commercial_event WHERE received_cents IS NOT NULL");

        return $this->render('platform/dashboard.html.twig', [
            'statistics' => $statistics,
            'contractual' => (int) $contractual,
            'received' => $received === null ? null : (int) $received,
            'agencies' => $em->getRepository(Conciergerie::class)->findBy([], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/agencies/new', name: 'platform_agency_new', methods: ['GET','POST'])]
    #[Route('/agencies/{id}', name: 'platform_agency', requirements: ['id' => '\d+'], methods: ['GET','POST'])]
    public function agency(Request $request, EntityManagerInterface $em, ?int $id = null): Response
    {
        $agency = $id === null ? new Conciergerie() : $em->find(Conciergerie::class, $id);
        if (!$agency) throw $this->createNotFoundException();
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('agency:'.($id ?? 'new'), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $saved = $em->wrapInTransaction(function () use ($em, $agency, $request, $id): Conciergerie {
                    if ($id !== null) $em->refresh($agency, LockMode::PESSIMISTIC_WRITE);
                    $this->saveAgency($agency, $request, $em, $id === null);

                    return $agency;
                });
                return $this->redirectToRoute('platform_agency', ['id' => $saved->getId()], Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $error = 'Ce code d’inscription est déjà utilisé.';
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }
        $staff = $id === null ? [] : $em->createQuery(
            "SELECT u.id, u.nom, u.prenom, u.emailVerified, u.ownerInvitationsAllowed FROM ".User::class." u
            JOIN u.concierge c WHERE IDENTITY(u.conciergerie) = :agency AND u.typeUser = 'CONCIERGE' ORDER BY u.id"
        )->setParameter('agency', $id)->getArrayResult();
        $db = $em->getConnection();
        $volumes = $id === null ? [] : [
            'Concierges' => count($staff),
            'Propriétaires' => $em->getRepository(User::class)->count(['conciergerie' => $id, 'typeUser' => 'PROPRIETAIRE']),
            'Appartements' => $db->fetchOne('SELECT COUNT(*) FROM appartement a JOIN proprietaire p ON p.id=a.id_proprietaire JOIN "user" u ON u.id=p.id_user WHERE u.conciergerie_id=?', [$id]),
            'Locations' => $db->fetchOne('SELECT COUNT(*) FROM location l JOIN appartement a ON a.id=l.appartement_id JOIN proprietaire p ON p.id=a.id_proprietaire JOIN "user" u ON u.id=p.id_user WHERE u.conciergerie_id=?', [$id]),
        ];

        return $this->render('platform/agency.html.twig', [
            'agency' => $agency, 'plans' => Conciergerie::PLANS, 'states' => Conciergerie::STATES,
            'staff' => $staff, 'volumes' => $volumes, 'error' => $error,
        ], new Response(status: $error === null ? 200 : 422));
    }

    #[Route('/agencies/{id}/concierges/{userId}/owner-invitations', name: 'platform_owner_invitations',
        requirements: ['id' => '\d+', 'userId' => '\d+'], methods: ['POST'])]
    public function ownerInvitations(int $id, int $userId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_PLATFORM_ADMIN');
        $action = $request->request->getString('action');
        if (!in_array($action, ['grant', 'revoke'], true)
            || !$this->isCsrfTokenValid("owner-invitations:$id:$userId:$action", $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $actor = $this->getUser();
        assert($actor instanceof PlatformAdmin);

        $em->wrapInTransaction(function () use ($em, $actor, $id, $userId, $action): void {
            $user = $em->createQuery("SELECT u FROM ".User::class." u JOIN u.concierge c
                WHERE u.id = :user AND IDENTITY(u.conciergerie) = :agency AND u.typeUser = 'CONCIERGE'")
                ->setParameters(['user' => $userId, 'agency' => $id])->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult();
            if (!$user instanceof User) {
                throw $this->createNotFoundException();
            }
            $allowed = $action === 'grant';
            $before = $user->ownerInvitationsAllowed;
            if ($allowed === $before) {
                return;
            }
            $user->ownerInvitationsAllowed = $allowed;
            $em->persist(new CommercialEvent($user->getConciergerie(), $actor,
                $allowed ? 'OWNER_INVITATIONS_GRANTED' : 'OWNER_INVITATIONS_REVOKED',
                ['userId' => $userId, 'before' => $before, 'after' => $allowed]));
        });

        return $this->redirectToRoute('platform_agency', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function saveAgency(Conciergerie $agency, Request $request, EntityManagerInterface $em, bool $isNew): void
    {
        $input = $request->request;
        $mode = $input->getString('code_mode');
        $name = trim($input->getString('name'));
        $plan = $input->getString('plan');
        $state = $input->getString('state');
        $billing = trim($input->getString('billing_email'));
        if ($name === '' || mb_strlen($name) > 255 || !in_array($plan, Conciergerie::PLANS, true)
            || !in_array($state, Conciergerie::STATES, true) || !in_array($mode, ['keep','generate','manual','revoke'], true)
            || ($billing !== '' && (strlen($billing) > 180 || !filter_var($billing, FILTER_VALIDATE_EMAIL)))) {
            throw new \InvalidArgumentException('Vérifiez les données de la conciergerie.');
        }
        try {
            $professionalEmail = $input->has('professional_email')
                ? ProfessionalContact::email($input->getString('professional_email')) : $agency->professionalEmail;
            $professionalPhone = $input->has('professional_phone')
                ? ProfessionalContact::phone($input->getString('professional_phone')) : $agency->professionalPhone;
        } catch (\InvalidArgumentException $exception) {
            throw new \InvalidArgumentException($exception->getMessage() === 'invalid_professional_phone'
                ? 'Vérifiez le téléphone général.' : 'Vérifiez l’adresse email générale.');
        }
        $directoryChanged = $professionalEmail !== $agency->professionalEmail || $professionalPhone !== $agency->professionalPhone;
        $agency->professionalEmail = $professionalEmail;
        $agency->professionalPhone = $professionalPhone;
        if ($isNew && $mode === 'keep') $mode = 'generate';
        $code = match ($mode) {
            'generate' => strtoupper(bin2hex(random_bytes(12))),
            'manual' => trim($input->getString('new_code')),
            'revoke' => null,
            default => $agency->getCodeSynchro(),
        };
        if ($mode === 'manual' && !preg_match('/^[A-Za-z0-9-]{5,40}$/D', $code)) {
            throw new \InvalidArgumentException('Utilisez 5 à 40 lettres, chiffres ou tirets pour le code.');
        }
        $previous = [$agency->plan, $agency->commercialState, $agency->staffLimit, $agency->monthlyCents];
        $agency->setNom($name)->setCodeSynchro($code);
        $agency->plan = $plan;
        $agency->commercialState = $state;
        $agency->staffLimit = self::number($input->getString('staff_limit'), 100000);
        $agency->monthlyCents = in_array($plan, ['FOUNDER','INTERNAL'], true) ? 0
            : (self::number($input->getString('monthly_cents'), 100000000) ?? 0);
        $agency->billingEmail = $billing ?: null;
        $agency->commercialNotes = mb_substr(trim($input->getString('notes')), 0, 4000) ?: null;
        $agency->acceptingRegistrations = $input->getBoolean('registrations');
        $agency->startedOn = self::date($input->getString('start'));
        $agency->trialEndsOn = $plan === 'FOUNDER' ? null : self::date($input->getString('trial_end'));
        $agency->paidThrough = self::date($input->getString('paid_through'));
        $agency->regularizeThrough = self::date($input->getString('regularize_through'));
        $amount = $plan === 'FOUNDER' ? null : self::number($input->getString('received'), 100000000);
        $actor = $this->getUser();
        assert($actor instanceof PlatformAdmin);
        $em->persist($agency);
        $em->persist(new CommercialEvent($agency, $actor, $isNew ? 'CREATED' : 'UPDATED', [
            'before' => $previous, 'after' => [$plan, $state, $agency->staffLimit, $agency->monthlyCents],
            'codeAction' => $mode, 'paidThrough' => $agency->paidThrough?->format('Y-m-d'),
            'trialEndsOn' => $agency->trialEndsOn?->format('Y-m-d'),
            'regularizeThrough' => $agency->regularizeThrough?->format('Y-m-d'),
            'registrations' => $agency->acceptingRegistrations,
            'directoryContactsChanged' => $directoryChanged,
        ], $amount));
    }

    #[Route('/requests', name: 'platform_requests', methods: ['GET'])]
    public function requests(EntityManagerInterface $em): Response
    {
        return $this->render('platform/requests.html.twig', [
            'requests' => $em->getRepository(AccessRequest::class)->findBy([], ['id' => 'DESC'], 200),
            'states' => AccessRequest::STATES,
        ]);
    }

    #[Route('/requests/{id}', name: 'platform_request_update', methods: ['POST'])]
    public function updateRequest(int $id, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('access:'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $entry = $em->find(AccessRequest::class, $id);
        if (!$entry) throw $this->createNotFoundException();
        $state = $request->request->getString('state');
        if (!in_array($state, AccessRequest::STATES, true)) return new Response('État invalide.', 422);
        $entry->state = $state;
        $entry->internalNotes = mb_substr(trim($request->request->getString('notes')), 0, 4000) ?: null;
        $em->flush();

        return $this->redirectToRoute('platform_requests', status: Response::HTTP_SEE_OTHER);
    }

    private static function number(string $value, int $max): ?int
    {
        if ($value === '') return null;
        if (!preg_match('/^\d{1,9}$/D', $value) || (int) $value > $max) {
            throw new \InvalidArgumentException('Vérifiez les montants et le quota.');
        }

        return (int) $value;
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        if ($value === '') return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new \InvalidArgumentException('Vérifiez les dates.');

        return $date;
    }
}

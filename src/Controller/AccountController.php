<?php

namespace App\Controller;

use App\Dto\ProfessionalContact;
use App\Entity\RefreshToken;
use App\Entity\User;
use App\Service\AccountActions;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class AccountController extends AbstractController
{
    #[Route('/api/me/professional-contact', name: 'api_account_professional_contact', methods: ['GET', 'PATCH'])]
    public function professionalContact(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        $headers = ['Cache-Control' => 'no-store'];
        if (!$user instanceof User || !$user->emailVerified || !$user->getConciergerie()
            || $user->getTypeUser() !== 'CONCIERGE' || !$user->getConcierge()) {
            return $this->json(['error' => 'forbidden'], 403, $headers);
        }

        if ($request->isMethod('PATCH')) {
            $fields = $this->readFields($request, ['professionalEmail', 'professionalPhone']);
            if ($fields === null) {
                return $this->json(['error' => 'invalid_professional_contact'], 400, $headers);
            }
            try {
                $email = isset($fields['professionalEmail']) ? ProfessionalContact::email($fields['professionalEmail']) : $user->professionalEmail;
                $phone = isset($fields['professionalPhone']) ? ProfessionalContact::phone($fields['professionalPhone']) : $user->professionalPhone;
            } catch (\InvalidArgumentException $exception) {
                return $this->json(['error' => $exception->getMessage()], 422, $headers);
            }

            $user->professionalEmail = $email;
            $user->professionalPhone = $phone;
            $em->flush();
        }

        return $this->json([
            'professionalEmail' => $user->professionalEmail,
            'professionalPhone' => $user->professionalPhone,
        ], 200, $headers);
    }

    #[Route('/api/me/profile', name: 'api_account_profile', methods: ['PATCH'])]
    public function updateProfile(
        Request $request,
        AccountActions $accounts,
        UserPasswordHasherInterface $passwords,
        EntityManagerInterface $em,
        #[Autowire(service: 'limiter.public_account')] RateLimiterFactoryInterface $limiter,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->error('authentication_required', 401);
        }

        $data = $this->readFields($request, ['nom', 'prenom', 'telephone', 'email', 'couleur', 'currentPassword']);
        if ($data === null) {
            return $this->error('invalid_profile', 400);
        }

        $profile = [];
        foreach (['nom' => 255, 'prenom' => 255, 'telephone' => 255, 'email' => 180] as $field => $limit) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = trim($data[$field]);
            if ($value === '' || mb_strlen($value) > $limit) {
                return $this->error('invalid_profile', 422);
            }
            $profile[$field] = $value;
        }

        $email = isset($profile['email']) ? strtolower($profile['email']) : $user->getEmail();
        if (isset($profile['email']) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->error('invalid_email', 422);
        }
        if ($email !== $user->getEmail()) {
            if (!$passwords->isPasswordValid($user, $data['currentPassword'] ?? '')) {
                return $this->error('incorrect_password', 422);
            }
            $rate = $limiter->create('change-email:'.$user->getId())->consume();
            if (!$rate->isAccepted()) {
                return $this->json(['error' => 'try_later'], 429, [
                    'Retry-After' => (string) max(1, $rate->getRetryAfter()->getTimestamp() - time()),
                    'Cache-Control' => 'no-store',
                ]);
            }
            if ($accounts->findEmail($email) !== null) {
                return $this->error('email_in_use', 409);
            }
        }

        if (isset($data['couleur'])) {
            $owner = $user->getProprietaire();
            if ($user->getTypeUser() !== 'PROPRIETAIRE' || $owner === null) {
                return $this->error('owner_color_only', 403);
            }
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/D', $data['couleur'])) {
                return $this->error('invalid_color', 422);
            }
            $owner->setCouleur(strtoupper($data['couleur']));
        }

        $user->setNom($profile['nom'] ?? $user->getNom())
            ->setPrenom($profile['prenom'] ?? $user->getPrenom())
            ->setTelephone($profile['telephone'] ?? $user->getTelephone());

        try {
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->error('email_in_use', 409);
        }

        if ($email !== $user->getEmail()) {
            $accounts->issue($user, 'change', $email);
            return $this->json($user, 202, ['X-Email-Confirmation-Required' => 'true'], ['groups' => ['user:me']]);
        }

        return $this->json($user, context: ['groups' => ['user:me']]);
    }

    #[Route('/api/me/password', name: 'api_account_password', methods: ['POST'])]
    public function changePassword(
        Request $request,
        UserPasswordHasherInterface $passwords,
        EntityManagerInterface $em,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->error('authentication_required', 401);
        }

        $data = $this->readFields($request, ['currentPassword', 'newPassword']);
        if ($data === null || !isset($data['currentPassword'], $data['newPassword'])) {
            return $this->error('invalid_password_request', 400);
        }
        $current = $data['currentPassword'];
        $next = $data['newPassword'];
        if (!$passwords->isPasswordValid($user, $current)) {
            return $this->error('incorrect_password', 422);
        }
        if (mb_strlen($next) < 8 || strlen($next) > 72 || str_contains($next, "\0") || $next === $current) {
            return $this->error('invalid_new_password', 422);
        }

        $updated = $em->wrapInTransaction(function (EntityManagerInterface $em) use ($user, $passwords, $next): bool {
            $updated = $em->createQuery('UPDATE '.User::class.' u SET u.password = :next WHERE u.id = :id AND u.password = :previous')
                ->setParameters([
                    'next' => $passwords->hashPassword($user, $next),
                    'id' => $user->getId(),
                    'previous' => $user->getPassword(),
                ])->execute();
            if ($updated !== 1) {
                return false;
            }

            $em->createQuery('DELETE FROM '.RefreshToken::class.' t WHERE t.username LIKE :identifier')
                ->setParameter('identifier', $user->getId().':%')
                ->execute();

            return true;
        });

        return $updated ? new Response(status: 204) : $this->error('incorrect_password', 422);
    }

    private function readFields(Request $request, array $allowed): ?array
    {
        $value = json_decode($request->getContent());
        if (!$value instanceof \stdClass) {
            return null;
        }

        $fields = get_object_vars($value);
        foreach ($fields as $name => $field) {
            if (!in_array($name, $allowed, true) || !is_string($field)) {
                return null;
            }
        }

        return $fields;
    }

    private function error(string $code, int $status): JsonResponse
    {
        return $this->json(['error' => $code], $status);
    }
}

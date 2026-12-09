<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\OfflineConflicts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class OfflineConflictController extends AbstractController
{
    #[Route('/api/offline-conflicts', methods: ['GET'])]
    public function list(Request $request, OfflineConflicts $conflicts): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->getConciergerie()?->getId()) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($conflicts->forUser($user, max(0, $request->query->getInt('after'))),
            headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/offline-conflicts/{id}/dismiss', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dismiss(int $id, OfflineConflicts $conflicts): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->getConciergerie()?->getId()) {
            throw $this->createAccessDeniedException();
        }

        return match ($conflicts->dismiss($user, $id)) {
            null => throw $this->createNotFoundException(),
            false => $this->json(['code' => 'conflict_already_resolved'], 409),
            true => new Response(null, 204, ['Cache-Control' => 'no-store']),
        };
    }
}

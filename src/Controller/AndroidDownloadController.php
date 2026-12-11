<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AndroidRelease;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AndroidDownloadController extends AbstractController
{
    private const NO_CACHE = ['Cache-Control' => 'no-store'];

    #[Route('/telechargement', name: 'site_download', methods: ['GET'])]
    public function page(AndroidRelease $releases): Response
    {
        return $this->render('site/download.html.twig', ['release' => $releases->latest()], new Response(headers: self::NO_CACHE));
    }

    #[Route('/telechargement/android', name: 'site_download_android', methods: ['GET'])]
    public function download(AndroidRelease $releases): Response
    {
        $release = $releases->latest();
        if ($release === null) {
            return $this->render('site/download.html.twig', ['release' => null], new Response(status: 404, headers: self::NO_CACHE));
        }

        return new RedirectResponse($release['downloadUrl'], headers: self::NO_CACHE);
    }

    #[Route('/api/app/version', name: 'api_app_version', methods: ['GET'])]
    public function version(AndroidRelease $releases): JsonResponse
    {
        $release = $releases->latest();

        return $release === null
            ? new JsonResponse(['code' => 'android_release_unavailable'], 503, self::NO_CACHE)
            : new JsonResponse($release, headers: self::NO_CACHE);
    }
}

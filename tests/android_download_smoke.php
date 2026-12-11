<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$directory = sys_get_temp_dir().'/concierway-download-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
foreach ([
    'APP_SECRET' => 'download-smoke-test', 'DEFAULT_URI' => 'http://localhost',
    'DATABASE_URL' => 'postgresql://test@localhost/test?serverVersion=16',
    'CORS_ALLOW_ORIGIN' => '^http://localhost$',
    'JWT_SECRET_KEY' => $directory.'/unused-private.pem',
    'JWT_PUBLIC_KEY' => $directory.'/unused-public.pem',
    'JWT_PASSPHRASE' => '',
    'CONCIERWAY_DOWNLOAD_DIRECTORY' => $directory,
] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}
$kernel = new Kernel('test', true);
$request = static fn (string $path) => $kernel->handle(Request::create($path));
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$manifest = $directory.'/android-stable.json';
$filename = $directory.'/concierway-1.0.apk';
$content = 'binary fixture only';
$data = [
    'versionName' => '1.0', 'versionCode' => 1, 'minSdk' => 26, 'releasedAt' => '2026-12-13',
    'downloadUrl' => '/downloads/concierway-1.0.apk',
    'sha256' => hash('sha256', $content), 'sizeBytes' => strlen($content), 'mandatory' => false,
];

try {
    $page = $request('/telechargement');
    $check($page->isSuccessful() && str_contains($page->getContent(), 'Aucune version stable')
        && !str_contains($page->getContent(), 'android-download.js'), 'Empty page must provide a fallback without a timer.');
    $check($request('/telechargement/android')->getStatusCode() === 404, 'Empty permalink must give 404.');
    $unavailable = $request('/api/app/version');
    $check($unavailable->getStatusCode() === 503 && json_decode($unavailable->getContent(), true) ===
        ['code' => 'android_release_unavailable'], 'Version endpoint must be public and explicit when empty.');
    $check($request('/api/appartements')->getStatusCode() === 401, 'Business API must remain protected.');

    file_put_contents($manifest, json_encode($data));
    $check($request('/api/app/version')->getStatusCode() === 503, 'A partial publication must remain unavailable.');
    file_put_contents($filename, $content);
    $response = $request('/api/app/version');
    $check($response->isSuccessful() && $response->headers->hasCacheControlDirective('no-store')
        && json_decode($response->getContent(), true) === $data, 'Version metadata must match the published APK.');
    $redirect = $request('/telechargement/android');
    $check($redirect->getStatusCode() === 302 && $redirect->headers->get('Location') === $data['downloadUrl']
        && $redirect->headers->hasCacheControlDirective('no-store'), 'Permalink must follow the manifest without caching.');
    $page = $request('/telechargement')->getContent();
    $check(str_contains($page, 'href="'.$data['downloadUrl'].'" download')
        && str_contains($page, 'Android 8.0 (API 26)') && str_contains($page, '13/12/2026'), 'The page must offer a native link without JS.');

    file_put_contents($filename, str_repeat('x', strlen($content)));
    touch($filename, time() + 2);
    $check($request('/api/app/version')->getStatusCode() === 503, 'Reject an APK of the correct size with a bad checksum.');
    file_put_contents($manifest, json_encode(array_replace($data, ['downloadUrl' => '//example.test/bad.apk'])));
    $check($request('/telechargement/android')->getStatusCode() === 404, 'Do not redirect to arbitrary manifest URLs.');
    echo "Android download: 10 Symfony checks passed.\n";
} finally {
    $kernel->shutdown();
    foreach ([$manifest, $filename] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($directory);
}

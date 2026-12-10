<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

final class AndroidRelease
{
    public function __construct(
        #[Autowire('%env(CONCIERWAY_DOWNLOAD_DIRECTORY)%')] private readonly string $directory,
        private readonly CacheInterface $cache,
    ) {}

    /** @return array{versionName: string, versionCode: int, minSdk: int, releasedAt: string, downloadUrl: string, sha256: string, sizeBytes: int, mandatory: bool}|null */
    public function latest(): ?array
    {
        $manifest = $this->directory.'/android-stable.json';
        if (is_link($manifest)) {
            return null;
        }
        $contents = @file_get_contents($manifest, length: 4097);
        if ($contents === false || strlen($contents) > 4096) {
            return null;
        }
        $data = json_decode($contents, true);
        $version = $data['versionName'] ?? null;
        $versionCode = $data['versionCode'] ?? null;
        $minSdk = $data['minSdk'] ?? null;
        $date = $data['releasedAt'] ?? null;
        $sha256 = $data['sha256'] ?? null;
        $size = $data['sizeBytes'] ?? null;
        $mandatory = $data['mandatory'] ?? null;
        if (!is_string($version) || !preg_match('/^[0-9]{1,9}\.[0-9]{1,9}(?:\.[0-9]{1,9})?$/D', $version)
            || !is_int($versionCode) || $versionCode < 1
            || !is_int($minSdk) || $minSdk < 1
            || !is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || !is_string($sha256) || !preg_match('/^[a-f0-9]{64}$/D', $sha256)
            || !is_int($size) || $size < 1 || !is_bool($mandatory)
        ) {
            return null;
        }

        $name = 'concierway-'.$version.'.apk';
        $url = '/downloads/'.$name;
        $apk = $this->directory.'/'.$name;
        clearstatcache(true, $apk);
        if (($data['downloadUrl'] ?? null) !== $url || is_link($apk) || !is_file($apk)) {
            return null;
        }
        $stat = @stat($apk);
        if ($stat === false || $stat['size'] !== $size) {
            return null;
        }

        // Recheck integrity when the immutable file is replaced, without hashing it on each API call.
        $key = 'android_apk_'.hash('sha256', serialize([$apk, $sha256, $stat['size'], $stat['ino'], $stat['mtime'], $stat['ctime']]));
        if (!$this->cache->get($key, static function () use ($apk, $sha256): bool {
            $actual = @hash_file('sha256', $apk);

            return $actual !== false && hash_equals($sha256, $actual);
        })) {
            return null;
        }

        return [
            'versionName' => $version, 'versionCode' => $versionCode, 'minSdk' => $minSdk,
            'releasedAt' => $date, 'downloadUrl' => $url, 'sha256' => $sha256,
            'sizeBytes' => $size, 'mandatory' => $mandatory,
        ];
    }
}

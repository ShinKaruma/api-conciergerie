<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$input = json_decode((string) file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
foreach ($input['settings'] as $name => $value) {
    $_SERVER[$name] = $_ENV[$name] = $value;
}
$kernel = new Kernel('test', true);
$server = [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    'CONTENT_TYPE' => $input['method'] === 'PATCH' ? 'application/merge-patch+json' : 'application/json',
    ...$input['headers'],
];
$request = Request::create($input['path'], $input['method'], server: $server,
    content: json_encode($input['payload'] === [] ? (object) [] : $input['payload'], JSON_THROW_ON_ERROR));
$response = $kernel->handle($request);
echo $response->getStatusCode();
$kernel->shutdown();

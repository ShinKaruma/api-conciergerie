<?php

declare(strict_types=1);

use App\Entity\Appartement;
use App\Entity\Concierge;
use App\Entity\Conciergerie;
use App\Entity\Location;
use App\Entity\LocationService;
use App\Entity\Proprietaire;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\StatutPrestation;
use App\Kernel;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$postgres = getenv('CONCIERGERIE_SMOKE_POSTGRES_URL') ?: null;
if ($postgres === null && !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    throw new RuntimeException('Run with PDO SQLite enabled.');
}

$directory = sys_get_temp_dir().'/conciergerie-management-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
$directory = str_replace('\\', '/', $directory);

try {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if ($key === false || !openssl_pkey_export($key, $privateKey)) {
        throw new RuntimeException('Could not generate test JWT keys.');
    }
    file_put_contents($directory.'/private.pem', $privateKey);
    file_put_contents($directory.'/public.pem', openssl_pkey_get_details($key)['key']);
    $testIp = '2001:db8:'.implode(':', str_split(bin2hex(random_bytes(6)), 4)).'::1';
    $settings = [
        'CONCIERGERIE_SMOKE_CLIENT_IP' => $testIp,
        'APP_ENV' => 'test',
        'APP_SECRET' => bin2hex(random_bytes(16)),
        'DATABASE_URL' => 'sqlite:///'.ltrim($directory, '/').'/management.sqlite',
        'DEFAULT_URI' => 'http://localhost',
        'CORS_ALLOW_ORIGIN' => '^http://localhost$',
        'CONCIERWAY_MAIL_FROM' => 'no-reply@example.test',
        'CONCIERWAY_CONTACT_TO' => 'contact@example.test',
        'CONCIERWAY_PUBLIC_URL' => 'http://localhost',
        'MAILER_DSN' => 'null://null',
        // Keep the existing business scenarios independent of test execution speed.
        'API_USER_BURST' => '500',
        'API_AGENCY_BURST' => '500',
        'JWT_SECRET_KEY' => $directory.'/private.pem',
        'JWT_PUBLIC_KEY' => $directory.'/public.pem',
        'JWT_PASSPHRASE' => '',
    ];
    if (str_starts_with($directory, '/')) {
        $settings['DATABASE_URL'] = 'sqlite:////'.ltrim($directory, '/').'/management.sqlite';
    }
    if ($postgres !== null) {
        $settings['DATABASE_URL'] = $postgres;
    }
    foreach ($settings as $name => $value) {
        $_SERVER[$name] = $_ENV[$name] = $value;
    }

    $kernel = new Kernel('test', true);
    $kernel->boot();
    $services = $kernel->getContainer()->get('test.service_container');
    $services->get('cache.api_traffic')->clear();
    $services->get('cache.rate_limiter')->clear();
    $em = $kernel->getContainer()->get('doctrine')->getManager();
    if ($postgres !== null && $em->getConnection()->createSchemaManager()->listTableNames() !== []) {
        throw new RuntimeException('Use an empty, disposable PostgreSQL test database.');
    }
    $mappingErrors = (new \Doctrine\ORM\Tools\SchemaValidator($em))->validateMapping();
    if ($mappingErrors !== []) {
        throw new RuntimeException('Invalid Doctrine mapping: '.json_encode($mappingErrors, JSON_THROW_ON_ERROR));
    }
    (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

    $makeOwner = static function (string $code) use ($em): Proprietaire {
        $agency = (new Conciergerie())->setNom('Test '.$code)->setCodeSynchro($code);
        $user = (new User())->setConciergerie($agency)
            ->setEmail(strtolower($code).'@example.test')
            ->setPassword(password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]))
            ->setRoles(['ROLE_USER'])->setType('PROPRIETAIRE')
            ->setNom('Owner')->setPrenom($code)->setTelephone('0000000000');
        $owner = (new Proprietaire())->setUser($user)->setCouleur('#000000');
        foreach ([$agency, $user, $owner] as $entity) {
            $em->persist($entity);
        }

        return $owner;
    };
    $ownerA = $makeOwner('TESTA');
    $ownerB = $makeOwner('TESTB');
    $peer = (new User())->setConciergerie($ownerA->getUser()->getConciergerie())
        ->setEmail('testpeer@example.test')
        ->setPassword(password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]))
        ->setRoles(['ROLE_USER'])->setType('PROPRIETAIRE')
        ->setNom('Owner')->setPrenom('Peer')->setTelephone('0000000000');
    $peerOwner = (new Proprietaire())->setUser($peer)->setCouleur('#000000');
    $em->persist($peerOwner);
    $staff = (new User())->setConciergerie($ownerA->getUser()->getConciergerie())
        ->setEmail('teststaff@example.test')
        ->setPassword(password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]))
        ->setRoles(['ROLE_USER'])->setType('CONCIERGE')
        ->setNom('Staff')->setPrenom('Test')->setTelephone('0000000000');
    $em->persist((new Concierge())->setUser($staff));
    $foreignStaff = (new User())->setConciergerie($ownerB->getUser()->getConciergerie())
        ->setEmail('foreignstaff@example.test')
        ->setPassword(password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]))
        ->setRoles(['ROLE_USER'])->setType('CONCIERGE')
        ->setNom('Staff')->setPrenom('Foreign')->setTelephone('0000000000');
    $em->persist((new Concierge())->setUser($foreignStaff));
    $apartment = (new Appartement())->setNom('Test apartment')->setLieu('Test street')
        ->setNumero('5')->setCodeCle('')->setCodePorte('')->setNbKitDispo(3)->setProprietaire($ownerA);
    $location = (new Location())->setAppartement($apartment)
        ->setDateDebut(new DateTime('2030-01-05T10:00:00Z'))->setDateFin(new DateTime('2030-01-07T10:00:00Z'));
    $service = (new Service())->setNom('Cleaning')
        ->setConciergerie($ownerA->getUser()->getConciergerie())->setTarif(4500);
    $pausedService = (new Service())->setNom('Inactive service')
        ->setConciergerie($ownerA->getUser()->getConciergerie())->setActif(false);
    $foreignService = (new Service())->setNom('Other agency service')
        ->setConciergerie($ownerB->getUser()->getConciergerie());
    $line = (new LocationService())->setLocation($location)->setService($service)
        ->setNomServiceApplique('Cleaning')->setQuantite(2);
    $completed = (new LocationService())->setLocation($location)->setService($service)
        ->setNomServiceApplique('Completed cleaning')->setStatut(StatutPrestation::REALISEE);
    $cancelled = (new LocationService())->setLocation($location)->setService($service)
        ->setNomServiceApplique('Cancelled cleaning')->setStatut(StatutPrestation::ANNULEE);
    foreach ([$apartment, $location, $service, $pausedService, $foreignService, $line, $completed, $cancelled] as $entity) {
        $em->persist($entity);
    }
    $em->flush();
    if ($postgres !== null) {
        // Recreate the pre-upgrade shape around already stored business data.
        $connection = $em->getConnection();
        $connection->executeStatement('DROP TABLE account_ticket, commercial_event, platform_admin, access_request, offline_conflict, offline_receipt');
        $connection->executeStatement('ALTER TABLE "user" DROP email_verified, DROP registration_until, DROP activation_pending,
            DROP owner_invitations_allowed, DROP professional_email, DROP professional_phone');
        foreach ($connection->createSchemaManager()->listTableIndexes('conciergerie') as $index) {
            if ($index->isUnique() && $index->getColumns() === ['code_synchro']) {
                $connection->executeStatement('DROP INDEX '.$connection->quoteIdentifier($index->getName()));
            }
        }
        $connection->executeStatement('ALTER TABLE conciergerie ALTER code_synchro TYPE VARCHAR(5),
            ALTER code_synchro SET NOT NULL, DROP plan, DROP commercial_state, DROP staff_limit, DROP monthly_cents,
            DROP accepting_registrations, DROP billing_email, DROP commercial_notes, DROP started_on,
            DROP trial_ends_on, DROP paid_through, DROP regularize_through, DROP professional_email, DROP professional_phone');
        foreach (['appartement', 'location', 'location_service', 'service'] as $table) {
            $connection->executeStatement('ALTER TABLE '.$table.' DROP revision');
        }
        foreach (['Version20261209110000', 'Version20261209113000', 'Version20261209140000', 'Version20261209143000', 'Version20261209150000', 'Version20261209152000', 'Version20261214100000'] as $version) {
            require_once dirname(__DIR__).'/migrations/'.$version.'.php';
            $class = 'DoctrineMigrations\\'.$version;
            $migration = new $class($connection, new \Psr\Log\NullLogger());
            $connection->transactional(static function () use ($connection, $migration): void {
                $migration->up($connection->createSchemaManager()->introspectSchema());
                foreach ($migration->getSql() as $query) {
                    $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
                }
            });
        }
        if ((int) $connection->fetchOne('SELECT revision FROM location WHERE id = ?', [$location->getId()]) !== 1) {
            throw new RuntimeException('An existing rental must survive the migrations with its initial revision.');
        }
    }
    $aptPath = '/api/appartements/'.$apartment->getId();
    $locationPath = '/api/locations/'.$location->getId();
    $servicePath = '/api/location_services/'.$line->getId();
    $locationId = $location->getId();
    $catalogId = $service->getId();
    $pausedId = $pausedService->getId();
    $foreignId = $foreignService->getId();
    $foreignOwner = '/api/proprietaires/'.$ownerB->getId();
    $kernel->shutdown();

    $mailLink = null;
    $retryAfter = null;
    $checks = 0;
    $request = static function (string $method, string $path, ?string $token, array $expected, array|object|null $payload = null, array $headers = []) use (&$checks, &$mailLink, &$retryAfter, $postgres, $testIp): array {
        $kernel = new Kernel('test', true);
        $kernel->boot();
        if ($postgres === null) {
            $kernel->getContainer()->get('doctrine')->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $testIp, ...$headers];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        if ($payload !== null) {
            $server['CONTENT_TYPE'] = $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json';
        }
        try {
            $request = Request::create($path, $method, server: $server,
                content: $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR));
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            $data = json_decode((string) $response->getContent(), true) ?? [];
            $status = $response->getStatusCode();
            $retryAfter = $response->headers->get('Retry-After');
            $mailLink = null;
            $debug = $kernel->getContainer()->get('test.service_container')->get('mailer.message_logger_listener');
            foreach ($debug->getEvents()->getEvents() as $event) {
                $message = $event->getMessage();
                if ($message instanceof \Symfony\Component\Mime\Email
                    && preg_match('~(/compte/action/[a-f0-9]{64})~', (string) $message->getTextBody(), $found)) {
                    $mailLink = $found[1];
                }
            }
            $displayPath = explode('?', $path, 2)[0];
            if (!in_array($status, $expected, true)) {
                throw new RuntimeException("$method $displayPath returned $status. ".($data['detail'] ?? $data['message'] ?? ''));
            }
            ++$checks;
            echo "$method $displayPath → $status\n";

            return $data;
        } finally {
            $kernel->shutdown();
        }
    };
    $expect = static function (bool $passed, string $message) use (&$checks): void {
        if (!$passed) {
            throw new RuntimeException($message);
        }
        ++$checks;
    };

    $login = static fn (string $email): string => $request('POST', '/api/login_check', null, [200], [
        'email' => $email, 'password' => 'fixture-password',
    ])['token'];
    $tokenA = $login('testa@example.test');
    $tokenB = $login('testb@example.test');
    $staffToken = $login('teststaff@example.test');
    $ownIri = '/api/proprietaires/'.$ownerA->getId();
    $peerIri = '/api/proprietaires/'.$peerOwner->getId();
    $apartmentCreate = [
        'nom' => 'Création fictive', 'lieu' => 'Rue de test', 'numero' => '7',
        'codeCle' => '', 'codePorte' => '', 'nbKitDispo' => 2,
    ];
    $request('POST', '/api/appartements', null, [401], $apartmentCreate + ['proprietaire' => $ownIri]);
    $request('POST', '/api/appartements', $tokenA, [400, 403, 404], $apartmentCreate + ['proprietaire' => $peerIri]);
    $request('POST', '/api/appartements', $staffToken, [400, 403, 404], $apartmentCreate + ['proprietaire' => $foreignOwner]);
    $request('POST', '/api/appartements', $tokenA, [400, 422], $apartmentCreate + ['proprietaire' => $ownIri, 'id' => 999]);
    $request('POST', '/api/appartements', $tokenA, [400, 422], $apartmentCreate + ['proprietaire' => ['id' => $ownerA->getId()]]);
    $request('POST', '/api/appartements', $tokenA, [422], $apartmentCreate);
    $request('POST', '/api/appartements', $tokenA, [422], ['proprietaire' => $ownIri]);
    $createdApartment = $request('POST', '/api/appartements', $tokenA, [201], $apartmentCreate + ['proprietaire' => $ownIri]);
    $expect($createdApartment['nbKitDispo'] === 2, 'The owner can create an apartment with available kits.');
    $request('DELETE', '/api/appartements/'.$createdApartment['id'], $tokenA, [204]);
    $peerApartment = $request('POST', '/api/appartements', $staffToken, [201], $apartmentCreate + ['proprietaire' => $peerIri]);
    $request('POST', '/api/locations', $tokenA, [403, 404], [
        'appartementId' => $peerApartment['id'],
        'dateDebut' => '2030-01-08T10:00:00Z',
        'dateFin' => '2030-01-09T10:00:00Z',
    ]);
    $request('DELETE', '/api/appartements/'.$peerApartment['id'], $staffToken, [204]);
    $detail = $request('GET', $locationPath, $tokenA, [200]);
    $expect(($detail['services'][0]['nomServiceApplique'] ?? null) === 'Cleaning'
        && ($detail['services'][0]['quantite'] ?? null) === 2, 'Rental detail must include service fields.');
    $planning = $request('GET', '/api/planning', $tokenA, [200]);
    $events = array_merge(...array_column($planning, 'events'));
    $expect(array_column($events, 'type') === ['ARRIVEE', 'DEPART'],
        'The planning must expose both reminder events.');
    $expect(array_column($events, 'nombreServicesPrevus') === [1, 1],
        'Only planned services count, regardless of quantity.');
    $expect((new DateTimeImmutable($events[0]['date']))->getTimestamp()
        === (new DateTimeImmutable('2030-01-05T10:00:00Z'))->getTimestamp()
        && ($events[0]['location']['appartement']['lieu'] ?? null) === 'Test street',
        'The arrival event must include its precise date and apartment address.');
    $catalog = array_column($request('GET', '/api/services?page=1', $tokenA, [200]), 'actif', 'id');
    $expect(($catalog[$catalogId] ?? null) === true && ($catalog[$pausedId] ?? null) === false
        && !array_key_exists($foreignId, $catalog), 'Catalog must identify active services and scope them to the agency.');
    $expect($request('GET', '/api/services?page=2', $tokenA, [200]) === [], 'Next page must be empty after the last result.');
    $association = ['locationId' => $locationId, 'quantite' => 3];
    $request('POST', '/api/location_services', $tokenA, [422], $association + ['serviceId' => $pausedId]);
    $request('POST', '/api/location_services', $tokenA, [404], $association + ['serviceId' => $foreignId]);
    $created = $request('POST', '/api/location_services', $tokenA, [201], $association + ['serviceId' => $catalogId]);
    $expect(($created['nomServiceApplique'] ?? null) === 'Cleaning' && ($created['quantite'] ?? null) === 3,
        'The created service must include the information needed for immediate display.');
    $detail = $request('GET', $locationPath, $tokenA, [200]);
    $expect(in_array($created['id'], array_column($detail['services'], 'id'), true),
        'The new service must be part of the rental detail after reloading.');
    $catalogInput = ['nom' => 'Welcome pack', 'typeTarification' => 'GRATUIT'];
    $request('POST', '/api/services', $tokenA, [403], $catalogInput);
    $newService = $request('POST', '/api/services', $staffToken, [201], $catalogInput);
    $newServicePath = '/api/services/'.$newService['id'];
    $expect(($newService['actif'] ?? null) === true && ($newService['tarif'] ?? null) === 0,
        'New catalog services must be active with a normalized rate.');
    $revised = $request('PATCH', $newServicePath, $staffToken, [200], [
        'nom' => 'Updated welcome pack', 'typeTarification' => 'UNITE', 'tarif' => 1250, 'dureeEstimee' => 30,
    ]);
    $expect($revised['nom'] === 'Updated welcome pack' && $revised['tarif'] === 1250
        && $revised['dureeEstimee'] === 30, 'Updated catalog details must match the submitted fields.');
    $archived = $request('PATCH', '/api/services/'.$catalogId, $staffToken, [200], ['actif' => false]);
    $expect($archived['actif'] === false, 'Removing a service must deactivate its catalog entry.');
    $afterArchive = $request('GET', $locationPath, $tokenA, [200]);
    $expect(in_array($created['id'], array_column($afterArchive['services'], 'id'), true),
        'Deactivating a service must preserve rental assignments.');
    $request('PATCH', $aptPath, $tokenB, [403, 404], ['nom' => 'Forbidden']);
    $request('PATCH', $aptPath, $tokenA, [400, 403, 422], ['proprietaire' => $foreignOwner]);
    $updated = $request('PATCH', $aptPath, $tokenA, [200], ['nom' => 'Renamed apartment']);
    $expect($updated['nom'] === 'Renamed apartment' && $updated['nbKitDispo'] === 3, 'Apartment patch must preserve unchanged fields.');
    $request('DELETE', $aptPath, $tokenA, [409]);
    $request('PATCH', $locationPath, $tokenA, [422], ['dateFin' => '2030-01-04T10:00:00Z']);
    $updated = $request('PATCH', $locationPath, $tokenA, [200], ['dateFin' => '2030-01-08T11:00:00+01:00']);
    $expect((new DateTimeImmutable($updated['dateFin']))->getTimestamp()
        === (new DateTimeImmutable('2030-01-08T10:00:00Z'))->getTimestamp(),
        'Rental patch must store the requested end date. Received '.$updated['dateFin']);

    $start = (new DateTimeImmutable('tomorrow 10:00'))->modify('+2 days');
    $booking = [
        'appartementId' => (int) basename($aptPath),
        'dateDebut' => $start->format(DATE_ATOM),
        'dateFin' => $start->modify('+3 hours')->format(DATE_ATOM),
    ];
    $request('POST', '/api/locations', null, [401], $booking);
    $request('POST', '/api/locations', $tokenB, [403, 404], $booking);
    $request('POST', '/api/locations', $tokenA, [404], array_replace($booking, ['appartementId' => 9999]));
    $request('POST', '/api/locations', $tokenA, [422], ['appartementId' => $booking['appartementId']]);
    $request('POST', '/api/locations', $tokenA, [422], array_replace($booking, ['dateFin' => $booking['dateDebut']]));
    $request('POST', '/api/locations', $tokenA, [400, 422], $booking + ['locataire' => ['id' => 1]]);
    $request('POST', '/api/locations', $tokenA, [400, 422], $booking + ['services' => []]);
    $createdBooking = $request('POST', '/api/locations', $tokenA, [201], $booking + [
        'locataire' => ['nom' => 'Fictif', 'prenom' => 'Test', 'telephone' => '0102030405'],
    ]);
    $expect(($createdBooking['locataire']['nom'] ?? null) === 'Fictif', 'New booking must include its new tenant.');
    $request('POST', '/api/locations', $staffToken, [409], $booking);
    $next = $request('POST', '/api/locations', $staffToken, [201], array_replace($booking, [
        'dateDebut' => $booking['dateFin'],
        'dateFin' => $start->modify('+6 hours')->format(DATE_ATOM),
    ]));
    $expect(($next['locataire'] ?? null) === null, 'A tenant must be optional and never inherited.');
    $bookingPath = '/api/locations/'.$createdBooking['id'];
    $request('PATCH', $bookingPath, $tokenA, [409], ['dateFin' => $start->modify('+4 hours')->format(DATE_ATOM)]);
    $request('GET', $bookingPath, $tokenA, [200]);
    $days = $request('GET', '/api/planning', $tokenA, [200]);
    $bookingEvents = array_filter(array_merge(...array_column($days, 'events')),
        static fn (array $event): bool => $event['location']['id'] === $createdBooking['id']);
    $expect(count($bookingEvents) === 2, 'The planning must show the new arrival and departure.');
    $calendar = $request('GET', '/api/calendar?from='.$start->format('Y-m-d').'&to='.$start->modify('+1 day')->format('Y-m-d'), $tokenA, [200]);
    $expect(in_array($createdBooking['id'], array_column($calendar, 'id'), true), 'Calendar must contain the new booking.');
    $request('DELETE', $bookingPath, $tokenA, [204]);
    $request('DELETE', '/api/locations/'.$next['id'], $staffToken, [204]);

    $foreignStaffToken = $login('foreignstaff@example.test');
    $emptyObject = (object) [];
    $assign = static function (string $type, ?int $tariff, int $quantity = 1) use ($request, $staffToken, $locationId): array {
        $catalog = $request('POST', '/api/services', $staffToken, [201], [
            'nom' => 'Fixture '.$type, 'typeTarification' => $type, 'tarif' => $tariff,
        ]);
        $assigned = $request('POST', '/api/location_services', $staffToken, [201], [
            'locationId' => $locationId, 'serviceId' => $catalog['id'], 'quantite' => $quantity,
        ]);

        return [$catalog['id'], '/api/location_services/'.$assigned['id'], $assigned['id']];
    };
    [, $freePath] = $assign('GRATUIT', null);
    [$unitCatalog, $unitPath, $unitId] = $assign('UNITE', 1200, 3);
    [, $hourPath] = $assign('HORAIRE', 3333);
    [, $customPath] = $assign('PERSONNALISE', null);
    [, $cancelPath, $cancelId] = $assign('UNITE', 700);
    $request('POST', $freePath.'/realiser', null, [401], $emptyObject);
    $request('POST', $freePath.'/realiser', $tokenA, [403], $emptyObject);
    $request('POST', $freePath.'/realiser', $foreignStaffToken, [403, 404], $emptyObject);
    $request('POST', $cancelPath.'/annuler', $tokenA, [403], $emptyObject);
    $request('POST', $cancelPath.'/annuler', $foreignStaffToken, [403, 404], $emptyObject);
    $request('POST', $freePath.'/realiser', $staffToken, [400, 422], ['statut' => 'REALISEE', 'montantTotal' => 999]);
    $request('POST', $freePath.'/realiser', $staffToken, [422], ['dureeReelle' => 15]);
    $free = $request('POST', $freePath.'/realiser', $staffToken, [200], $emptyObject);
    $expect($free['statut'] === 'REALISEE' && $free['montantTotal'] === 0
        && $free['dateRealisation'] !== null && $free['realiseParId'] > 0,
        'Free realization must retain an audit actor, date and zero amount.');
    $request('PATCH', '/api/services/'.$unitCatalog, $staffToken, [200], ['nom' => 'Updated catalog', 'tarif' => 9999]);
    $unit = $request('POST', $unitPath.'/realiser', $staffToken, [200], $emptyObject);
    $expect($unit['montantTotal'] === 3600 && $unit['tarifUnitaireApplique'] === 1200
        && $unit['nomServiceApplique'] === 'Fixture UNITE', 'Catalog edits must preserve the price and label at assignment.');
    $request('POST', $hourPath.'/realiser', $staffToken, [422], $emptyObject);
    $request('POST', $hourPath.'/realiser', $staffToken, [422], ['dureeReelle' => -5]);
    $hour = $request('POST', $hourPath.'/realiser', $staffToken, [200], ['dureeReelle' => 45]);
    $expect($hour['montantTotal'] === 2500 && $hour['dureeReelle'] === 45, 'Hourly calculation must round to cents.');
    $request('POST', $customPath.'/realiser', $staffToken, [422], $emptyObject);
    $custom = $request('POST', $customPath.'/realiser', $staffToken, [200], ['montantPersonnalise' => 7210]);
    $expect($custom['montantTotal'] === 7210, 'Custom prices must be accepted in cents.');
    $request('POST', $cancelPath.'/annuler', $staffToken, [422], ['dureeReelle' => 1]);
    $canceled = $request('POST', $cancelPath.'/annuler', $staffToken, [200], $emptyObject);
    $expect($canceled['statut'] === 'ANNULEE' && $canceled['dateAnnulation'] !== null
        && $canceled['annuleParId'] > 0 && $canceled['montantTotal'] === null,
        'Cancellation must retain the actor and date without billing the assignment.');
    $request('POST', $freePath.'/realiser', $staffToken, [409], $emptyObject);
    $request('POST', $freePath.'/annuler', $staffToken, [409], $emptyObject);
    $request('POST', $cancelPath.'/realiser', $staffToken, [409], $emptyObject);
    $request('POST', $cancelPath.'/annuler', $staffToken, [409], $emptyObject);
    $servicesById = array_column($request('GET', $locationPath, $tokenA, [200])['services'], null, 'id');
    $expect($servicesById[$unitId]['montantTotal'] === 3600 && $servicesById[$cancelId]['statut'] === 'ANNULEE',
        'Rental detail must retain the realized amount and the canceled assignment.');

    $key = static fn (int $number, ?int $revision = null): array => [
        'HTTP_IDEMPOTENCY_KEY' => sprintf('688bb694-afb5-435a-93bb-%012d', $number),
        ...($revision === null ? [] : ['HTTP_X_BASE_REVISION' => (string) $revision]),
    ];
    $receipt = $request('POST', '/api/locations', $tokenA, [201], $booking, $key(1));
    $overlap = $request('POST', '/api/locations', $staffToken, [409], $booking, $key(100));
    $expect(($overlap['code'] ?? null) === 'rental_overlap', 'The offline client needs a specific conflict for a rejected booking.');
    $expect($request('POST', '/api/locations', $staffToken, [409], $booking, $key(100)) === $overlap,
        'A retransmission must preserve the overlap outcome.');
    $repaired = array_replace($booking, ['dateDebut' => $start->modify('+12 hours')->format(DATE_ATOM),
        'dateFin' => $start->modify('+15 hours')->format(DATE_ATOM)]);
    $repairedReceipt = $request('POST', '/api/locations', $staffToken, [201], $repaired, $key(101));
    $request('DELETE', '/api/locations/'.$repairedReceipt['id'], $staffToken, [204]);
    $expect($receipt === $request('POST', '/api/locations', $tokenA, [201], $booking, $key(1)),
        'A lost response must replay the original rental ID and revision.');
    $changedBooking = array_replace($booking, ['dateFin' => $start->modify('+2 hours')->format(DATE_ATOM)]);
    $expect($request('POST', '/api/locations', $tokenA, [409], $changedBooking, $key(1))['code'] === 'idempotency_key_reused',
        'An operation key must be bound to the exact request.');
    $request('POST', '/api/locations', $tokenB, [403, 404], $booking, $key(1));
    $queuedPath = '/api/locations/'.$receipt['id'];
    $patch = ['dateFin' => $changedBooking['dateFin']];
    $updated = $request('PATCH', $queuedPath, $tokenA, [200], $patch, $key(2, $receipt['revision']));
    $expect($updated['revision'] > $receipt['revision'], 'An edit must advance the revision.');
    $expect($updated === $request('PATCH', $queuedPath, $tokenA, [200], $patch, $key(2, $receipt['revision'])),
        'Replaying a committed update must return its original revision.');
    $conflict = $request('PATCH', $queuedPath, $staffToken, [409], $patch, $key(3, $receipt['revision']));
    $expect($conflict['code'] === 'stale_revision' && $conflict['conflictId'] > 0,
        'A second actor must get a persistent optimistic conflict.');
    $expect($conflict === $request('PATCH', $queuedPath, $staffToken, [409], $patch, $key(3, $receipt['revision'])),
        'Replaying a stale operation must return the same conflict.');
    $expect(count($request('GET', '/api/offline-conflicts', $tokenA, [200])['items']) === 1,
        'The owner must see a conflict created by a concierge on their property.');
    $expect($request('GET', '/api/offline-conflicts', $tokenB, [200])['items'] === [],
        'A different agency must see none of these conflicts.');
    $dismiss = '/api/offline-conflicts/'.$conflict['conflictId'].'/dismiss';
    $request('POST', $dismiss, $tokenB, [404]);
    $resolution = $key(30, $updated['revision']) + ['HTTP_X_RESOLVE_CONFLICT' => (string) $conflict['conflictId']];
    $request('PATCH', $queuedPath, $tokenA, [422], ['dateFin' => $start->modify('-1 hour')->format(DATE_ATOM)], $resolution);
    $expect(count($request('GET', '/api/offline-conflicts', $tokenA, [200])['items']) === 1,
        'A failed validation must roll back a resolution claim.');
    $request('PATCH', $queuedPath, $tokenA, [409], $patch, $resolution);
    $resolution['HTTP_IDEMPOTENCY_KEY'] = $key(31)['HTTP_IDEMPOTENCY_KEY'];
    $updated = $request('PATCH', $queuedPath, $tokenA, [200], $patch, $resolution);
    $request('POST', $dismiss, $staffToken, [409]);
    $request('PATCH', $queuedPath, $tokenB, [404], $patch, $key(3, $receipt['revision']));
    $request('DELETE', $queuedPath, $tokenA, [204], null, $key(4, $updated['revision']));
    $request('DELETE', $queuedPath, $tokenA, [204], null, $key(4, $updated['revision']));
    $request('GET', $queuedPath, $tokenA, [404]);
    $assignment = $request('GET', $servicePath, $staffToken, [200]);
    $actionRevision = $assignment['revision'];
    $action = $request('POST', $servicePath.'/annuler', $staffToken, [200], (object) [], $key(5, $actionRevision));
    $expect($action === $request('POST', $servicePath.'/annuler', $staffToken, [200], (object) [], $key(5, $actionRevision)),
        'Replaying a service action must not run a second transition.');
    $expect($request('POST', $servicePath.'/realiser', $staffToken, [409], (object) [], $key(6, $actionRevision))['code'] === 'stale_revision',
        'A competing action must keep the original service transition.');
    if ($postgres !== null) {
        $race = static function (array $operations) use (&$settings, $directory): array {
            $workers = [];
            foreach ($operations as $operation) {
                $fixture = $directory.'/race-'.bin2hex(random_bytes(6));
                file_put_contents($fixture.'.json', json_encode($operation + ['settings' => $settings], JSON_THROW_ON_ERROR));
                $process = proc_open([PHP_BINARY, __DIR__.'/offline_concurrency_worker.php', $fixture.'.json'],
                    [0 => ['file', $fixture.'.json', 'r'], 1 => ['file', $fixture.'.out', 'w'],
                        2 => ['file', $fixture.'.err', 'w']], $pipes);
                if (!is_resource($process)) throw new RuntimeException('Could not launch PostgreSQL race worker.');
                $workers[] = [$process, $fixture];
            }
            $statuses = [];
            foreach ($workers as [$process, $fixture]) {
                $status = proc_close($process);
                $output = trim((string) file_get_contents($fixture.'.out'));
                if (!preg_match('/^[1-5]\d\d$/D', $output)) {
                    $diagnostic = (string) file_get_contents($fixture.'.err');
                    preg_match('/^PHP Fatal error:\s*(.*)$/m', $diagnostic, $fatal);
                    throw new RuntimeException('PostgreSQL race worker failed ('.$status.'): '.($fatal[1] ?? substr($diagnostic, -350)));
                }
                $statuses[] = (int) $output;
            }
            sort($statuses);

            return $statuses;
        };
        // Build the worker container once so route compilation does not dominate the race.
        $warm = new Kernel('test', true);
        $warm->boot();
        $warm->shutdown();
        $raceBooking = $request('POST', '/api/locations', $tokenA, [201], $booking, $key(40));
        $racePath = '/api/locations/'.$raceBooking['id'];
        $first = ['method' => 'PATCH', 'path' => $racePath, 'token' => $tokenA,
            'payload' => ['dateFin' => $start->modify('+2 hours')->format(DATE_ATOM)],
            'headers' => $key(41, $raceBooking['revision'])];
        $second = ['method' => 'PATCH', 'path' => $racePath, 'token' => $staffToken,
            'payload' => ['dateFin' => $start->modify('+90 minutes')->format(DATE_ATOM)],
            'headers' => $key(42, $raceBooking['revision'])];
        $expect($race([$first, $second]) === [200, 409], 'Concurrent edits must have exactly one winner.');
        $open = $request('GET', '/api/offline-conflicts', $tokenA, [200])['items'];
        $raceConflict = array_values(array_filter($open,
            static fn (array $row): bool => $row['entityId'] === $raceBooking['id'] && $row['resource'] === 'locations'))[0]['id'];
        $dismissAction = ['method' => 'POST', 'path' => '/api/offline-conflicts/'.$raceConflict.'/dismiss',
            'headers' => [], 'payload' => null];
        $expect($race([$dismissAction + ['token' => $staffToken], $dismissAction + ['token' => $tokenA]]) === [204, 409],
            'Only one concurrent resolution may close the same conflict.');
        $request('DELETE', $racePath, $tokenA, [204]);
        $claimA = ['method' => 'POST', 'path' => '/api/locations', 'token' => $tokenA,
            'payload' => $booking, 'headers' => $key(50)];
        $claimB = array_replace($claimA, ['token' => $staffToken, 'headers' => $key(51)]);
        $expect($race([$claimA, $claimB]) === [201, 409], 'Concurrent overlapping bookings must serialize by apartment.');
        $all = $request('GET', '/api/locations?appartement='.$apartment->getId(), $tokenA, [200]);
        $conflicting = array_values(array_filter($all, static fn (array $row): bool =>
            (new DateTimeImmutable($row['dateDebut']))->getTimestamp() === $start->getTimestamp()));
        $expect(count($conflicting) === 1, 'Only one overlapping booking can be stored.');
        $request('DELETE', '/api/locations/'.$conflicting[0]['id'], $tokenA, [204]);

        [, $raceService] = $assign('GRATUIT', null);
        $serviceRevision = $request('GET', $raceService, $staffToken, [200])['revision'];
        $complete = ['method' => 'POST', 'path' => $raceService.'/realiser', 'token' => $staffToken,
            'payload' => (object) [], 'headers' => $key(52, $serviceRevision)];
        $cancel = array_replace($complete, ['path' => $raceService.'/annuler', 'headers' => $key(53, $serviceRevision)]);
        $expect($race([$complete, $cancel]) === [200, 409], 'Concurrent service transitions must have exactly one winner.');
    }
    $aptRevision = $request('GET', $aptPath, $tokenA, [200])['revision'];
    $request('PATCH', $aptPath, $tokenA, [200], ['nom' => 'Appartement test à jour']);
    $aptConflict = $request('PATCH', $aptPath, $staffToken, [409],
        ['nom' => 'Nom proposé', 'codeCle' => 'fixture-code-should-not-be-shared'], $key(102, $aptRevision));
    $rows = array_column($request('GET', '/api/offline-conflicts', $tokenA, [200])['items'], null, 'id');
    $aptRow = $rows[$aptConflict['conflictId']];
    $expect($aptRow['comparison']['proposed'] === ['nom' => 'Nom proposé']
        && $aptRow['comparison']['server']['nom'] === 'Appartement test à jour',
        'The apartment conflict must expose the intended label and omit access codes.');
    $request('PATCH', $aptPath, $tokenA, [200], ['nom' => 'Nom corrigé'],
        $key(103, $aptRow['serverRevision']) + ['HTTP_X_RESOLVE_CONFLICT' => (string) $aptConflict['conflictId']]);

    $catalogPath = '/api/services/'.$unitCatalog;
    $catalogRevision = $request('GET', $catalogPath, $staffToken, [200])['revision'];
    $request('PATCH', $catalogPath, $staffToken, [200], ['tarif' => 1350]);
    $catalogConflict = $request('PATCH', $catalogPath, $staffToken, [409], ['tarif' => 1400], $key(104, $catalogRevision));
    $rows = array_column($request('GET', '/api/offline-conflicts', $staffToken, [200])['items'], null, 'id');
    $catalogRow = $rows[$catalogConflict['conflictId']];
    $expect($catalogRow['comparison']['proposed'] === ['tarif' => 1400] && $catalogRow['comparison']['server']['tarif'] === 1350,
        'The catalog conflict must expose the price proposal and detection snapshot.');
    $request('PATCH', $catalogPath, $staffToken, [200], ['tarif' => 1380],
        $key(105, $catalogRow['serverRevision']) + ['HTTP_X_RESOLVE_CONFLICT' => (string) $catalogConflict['conflictId']]);

    $request('DELETE', $locationPath, $tokenB, [403, 404]);
    $request('DELETE', $locationPath, $tokenA, [204]);
    $request('GET', $servicePath, $tokenA, [404]);
    $request('DELETE', $aptPath, $tokenA, [204]);
    $request('GET', $aptPath, $tokenA, [404]);
    $rows = array_column($request('GET', '/api/offline-conflicts', $staffToken, [200])['items'], null, 'id');
    $expect($rows[$aptConflict['conflictId']] === [
        'id' => $aptConflict['conflictId'], 'outcome' => 'target_unavailable', 'resolved' => true,
    ], 'The author must see a redacted outcome when the former target no longer exists.');
    $otherRows = array_column($request('GET', '/api/offline-conflicts', $tokenB, [200])['items'], null, 'id');
    $expect(!isset($otherRows[$aptConflict['conflictId']]), 'Another agency must not see the redacted outcome.');

    $cookies = [];
    $browserIp = $testIp;
    $browser = static function (string $method, string $path, int $expected, array $fields = []) use (&$cookies, &$checks, &$browserIp): string {
        $kernel = new Kernel('test', true);
        $kernel->boot();
        try {
            $response = $kernel->handle(Request::create($path, $method, $fields, $cookies, server: ['REMOTE_ADDR' => $browserIp]));
            foreach ($response->headers->getCookies() as $cookie) {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
            if ($response->getStatusCode() !== $expected) {
                $displayPath = preg_replace('~^(/compte/action/)[a-f0-9]{64}$~D', '$1[redacted]', $path);
                throw new RuntimeException("$method $displayPath returned ".$response->getStatusCode().", expected $expected.");
            }
            ++$checks;
            return (string) $response->getContent();
        } finally {
            $kernel->shutdown();
        }
    };
    $csrf = static function (string $html, string $name = '_token'): string {
        if (!preg_match('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $html, $match)) {
            throw new RuntimeException('Form missing CSRF field.');
        }

        return html_entity_decode($match[1]);
    };
    $confirmLink = static function (?string $link, array $fields = []) use ($browser, $csrf): string {
        if ($link === null) throw new RuntimeException('The mail transport did not capture an account link.');
        $page = $browser('GET', $link, 200);

        return $browser('POST', $link, 200, $fields + ['_token' => $csrf($page)]);
    };

    foreach (['/','/fonctionnalites','/application','/tarification','/informations/confidentialite'] as $page) {
        $expect(str_contains($browser('GET', $page, 200), 'Concierway'), 'Public page missing the product name.');
    }
    $browser('GET', '/admin', 302);
    $browser('POST', '/contact', 403, ['contact' => 'Fictif']);
    $contact = $csrf($browser('GET', '/contact', 200));
    $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = 'smtp://127.0.0.1:1';
    $browser('POST', '/contact', 303, ['_token' => $contact, 'contact' => 'Contact Fictif',
        'email' => 'site@example.test', 'agency' => 'Agence Démo', 'staff' => '5', 'apartments' => '20']);
    $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = 'null://null';

    $adminKernel = new Kernel('test', true);
    $adminKernel->boot();
    $adminEm = $adminKernel->getContainer()->get('doctrine')->getManager();
    $adminEm->persist(new \App\Entity\PlatformAdmin('admin@example.test', password_hash('admin-fixture-password', PASSWORD_BCRYPT)));
    $adminEm->flush();
    $adminKernel->shutdown();
    $loginPage = $browser('GET', '/admin/login', 200);
    $browser('POST', '/admin/login', 302, ['_csrf_token' => $csrf($loginPage, '_csrf_token'),
        '_username' => 'teststaff@example.test', '_password' => 'fixture-password']);
    $browser('GET', '/admin', 302);
    $loginPage = $browser('GET', '/admin/login', 200);
    $browser('POST', '/admin/login', 302, ['_csrf_token' => $csrf($loginPage, '_csrf_token'),
        '_username' => 'admin@example.test', '_password' => 'admin-fixture-password']);
    $expect(str_contains($browser('GET', '/admin', 200), 'Tableau de bord'), 'Platform admin login did not start a session.');
    $expect(str_contains($browser('GET', '/admin/requests', 200), 'Agence Démo'), 'The contact request was not persisted.');
    $newAgency = $browser('GET', '/admin/agencies/new', 200);
    $agencyFields = ['_token' => $csrf($newAgency), 'name' => 'Conciergerie Fictive', 'plan' => 'FOUNDER',
        'state' => 'ACTIVE', 'code_mode' => 'manual', 'new_code' => 'FOUNDER-FIXTURE', 'registrations' => '1',
        'monthly_cents' => '100', 'staff_limit' => '1', 'trial_end' => '2030-01-01'];
    $browser('POST', '/admin/agencies/new', 303, $agencyFields);
    $browser('POST', '/admin/agencies/new', 422, $agencyFields);
    $expect(str_contains($browser('GET', '/admin', 200), 'Conciergerie Fictive'), 'Founder agency missing.');
    $browserIp = '2001:db8:1100::2';
    $pendingAddress = ['email' => 'pending-owner@example.test'];
    $ownerDraft = $pendingAddress + ['nom' => 'Précréé', 'prenom' => 'Fictif'];
    $request('POST', '/api/proprietaires', $tokenA, [403], $ownerDraft, $key(200));
    $request('POST', '/api/proprietaires', $staffToken, [422], ['nom' => ''], $key(201));
    $ownerReceipt = $request('POST', '/api/proprietaires', $staffToken, [201], $ownerDraft, $key(202));
    $expect($mailLink === null && $ownerReceipt['revision'] === 1,
        'Precreation must return a receipt without sending an email.');
    // The client loses the first response and retries the same payload and key.
    $replayedOwner = $request('POST', '/api/proprietaires', $staffToken, [201], $ownerDraft, $key(202));
    $receiptCheck = new Kernel('test', true);
    $receiptCheck->boot();
    $receiptDb = $receiptCheck->getContainer()->get('doctrine')->getConnection();
    $ownerIds = $receiptDb->fetchFirstColumn('SELECT p.id FROM proprietaire p JOIN "user" u ON u.id = p.id_user WHERE u.email = ?',
        [$pendingAddress['email']]);
    $receiptCheck->shutdown();
    $expect($replayedOwner === $ownerReceipt && array_map('intval', $ownerIds) === [$replayedOwner['id']],
        'Losing the original response and retrying must return the original owner ID without a duplicate.');
    $duplicate = $request('POST', '/api/proprietaires', $staffToken, [409],
        array_replace($ownerDraft, ['email' => strtoupper($pendingAddress['email'])]), $key(203));
    $expect(($duplicate['code'] ?? null) === 'owner_email_unavailable', 'Duplicate owner email was not classified.');
    $expect($request('POST', '/api/proprietaires', $staffToken, [409],
        array_replace($ownerDraft, ['email' => strtoupper($pendingAddress['email'])]), $key(203)) === $duplicate,
        'Replaying a duplicate email must preserve the conflict reason.');
    $pendingId = $ownerReceipt['id'];
    $pendingIri = '/api/proprietaires/'.$pendingId;
    $foreignToken = $login('foreignstaff@example.test');
    if ($postgres !== null) {
        $concurrentDraft = array_replace($ownerDraft, ['email' => 'concurrent-owner@example.test']);
        $post = ['method' => 'POST', 'path' => '/api/proprietaires', 'payload' => $concurrentDraft];
        $expect($race([
            $post + ['token' => $staffToken, 'headers' => $key(206)],
            $post + ['token' => $staffToken, 'headers' => $key(206)],
        ]) === [201, 201], 'A replay racing the original owner creation must re-use its receipt.');
        $sameEmail = array_replace($concurrentDraft, ['email' => 'cross-agency-race@example.test']);
        $post['payload'] = $sameEmail;
        $expect($race([
            $post + ['token' => $staffToken, 'headers' => $key(207)],
            $post + ['token' => $foreignToken, 'headers' => $key(208)],
        ]) === [201, 409], 'Concurrent owner creation in different agencies must reserve an address only once.');
    }
    $request('GET', $pendingIri, $foreignToken, [404]);
    $request('POST', '/api/appartements', $foreignToken, [400, 403, 404, 422],
        $apartmentCreate + ['proprietaire' => $pendingIri]);
    $pendingApartment = $request('POST', '/api/appartements', $staffToken, [201],
        $apartmentCreate + ['proprietaire' => $pendingIri], $key(204));
    $pendingBooking = $request('POST', '/api/locations', $staffToken, [201],
        array_replace($booking, ['appartementId' => $pendingApartment['id']]), $key(205));
    $request('POST', '/api/login_check', null, [401], $pendingAddress + ['password' => 'fixture-password']);
    $request('POST', $pendingIri.'/invitation', $staffToken, [403]);
    $request('POST', $pendingIri.'/invitation', $tokenA, [403]);

    $contactPath = '/api/me/professional-contact';
    $general = '/api/conciergerie/me';
    $emptyContact = ['professionalEmail' => null, 'professionalPhone' => null];
    $request('GET', $contactPath, null, [401]);
    $request('GET', $contactPath, $tokenA, [403]);
    $request('PATCH', $contactPath, $tokenA, [403], ['professionalEmail' => 'owner@example.test']);
    $expect($request('GET', $contactPath, $staffToken, [200]) === $emptyContact,
        'Personal details must not populate professional details automatically.');
    $baselineProfile = $request('GET', '/api/me', $staffToken, [200]);
    $request('PATCH', $contactPath, $staffToken, [400], ['id' => $foreignStaff->getId(), 'professionalEmail' => 'override@example.test']);
    $request('PATCH', $contactPath, $staffToken, [400], ['ownerInvitationsAllowed' => 'true']);
    $request('PATCH', '/api/me/profile', $staffToken, [400], ['ownerInvitationsAllowed' => 'true']);
    $request('PATCH', $contactPath, $staffToken, [422], ['professionalEmail' => 'invalid', 'professionalPhone' => '0123456789']);
    $request('PATCH', $contactPath, $staffToken, [422], ['professionalPhone' => 'javascript:123']);
    $expect($request('GET', $contactPath, $staffToken, [200]) === $emptyContact,
        'A rejected update must not publish the other field.');
    $published = ['professionalEmail' => 'office@example.test', 'professionalPhone' => '+33 1 02 03 04 05'];
    $expect($request('PATCH', $contactPath, $staffToken, [200], $published) === $published,
        'A concierge must be able to publish professional details.');
    $afterProfile = $request('GET', '/api/me', $staffToken, [200]);
    $expect($baselineProfile['email'] === $afterProfile['email'] && $baselineProfile['telephone'] === $afterProfile['telephone'],
        'Professional publication changed the personal account.');
    $expect($request('GET', $contactPath, $foreignToken, [200]) === $emptyContact,
        'Publication for one concierge changed another account.');

    $agencyId = $ownerA->getUser()->getConciergerie()->getId();
    $adminAgency = '/admin/agencies/'.$agencyId;
    $invitePath = $adminAgency.'/concierges/'.$staff->getId().'/owner-invitations';
    $agencyPage = $browser('GET', $adminAgency, 200);
    $expect(!str_contains($agencyPage, $pendingAddress['email']) && !str_contains($agencyPage, 'testa@example.test'),
        'The administration page exposed owner email addresses.');
    $formFields = array_replace($agencyFields, ['_token' => $csrf($agencyPage), 'name' => 'Test TESTA', 'plan' => 'INTERNAL',
        'code_mode' => 'keep', 'professional_email' => 'agency@example.test', 'professional_phone' => '01 02 03 04 05']);
    $browser('POST', $adminAgency, 403, array_replace($formFields, ['_token' => 'bad']));
    $browser('POST', $adminAgency, 422, array_replace($formFields, ['professional_phone' => 'invalid']));
    $browser('POST', $adminAgency, 303, $formFields);
    $agencyContacts = $request('GET', $general, $tokenA, [200]);
    $expect($agencyContacts['email'] === 'agency@example.test' && $agencyContacts['telephone'] === '01 02 03 04 05',
        'Agency contact details did not reach the owner directory.');
    $browser('POST', $adminAgency, 303, array_replace($formFields, ['professional_email' => '', 'professional_phone' => '']));
    $agencyContacts = $request('GET', $general, $tokenA, [200]);
    $expect($agencyContacts['email'] === null && $agencyContacts['telephone'] === null,
        'An empty administrative form field must withdraw the published agency contact.');

    $permissionFields = static function (string $page, string $path, string $action) use ($csrf): array {
        $offset = strpos($page, 'action="'.$path.'"');
        if ($offset === false) throw new RuntimeException('Invitation form missing.');

        return ['_token' => $csrf(substr($page, $offset)), 'action' => $action];
    };
    $request('POST', $invitePath, $staffToken, [302, 401, 403], ['action' => 'grant']);
    $browser('POST', $invitePath, 403, ['_token' => 'bad', 'action' => 'grant']);
    $grant = $permissionFields($browser('GET', $adminAgency, 200), $invitePath, 'grant');
    $browser('POST', $invitePath, 303, $grant);
    $browser('POST', $invitePath, 303, $grant);
    $revoke = $permissionFields($browser('GET', $adminAgency, 200), $invitePath, 'revoke');
    $expect($grant['_token'] !== $revoke['_token'], 'Grant and revoke must have action-specific CSRF protection.');
    $browser('POST', $invitePath, 403, array_replace($grant, ['action' => 'revoke']));
    $foreignAgency = '/admin/agencies/'.$ownerB->getUser()->getConciergerie()->getId();
    $foreignInvite = $foreignAgency.'/concierges/'.$foreignStaff->getId().'/owner-invitations';
    $browser('POST', $foreignInvite, 303,
        $permissionFields($browser('GET', $foreignAgency, 200), $foreignInvite, 'grant'));
    $request('POST', $pendingIri.'/invitation', $foreignToken, [404]);
    $request('POST', $pendingIri.'/invitation', $staffToken, [202]);
    $expiredActivation = $mailLink;
    $expect(is_string($expiredActivation), 'An authorized invitation must issue a link.');
    $browser('POST', $invitePath, 303, $revoke);
    $request('POST', $pendingIri.'/invitation', $staffToken, [403]);
    $expect($mailLink === null && !$request('GET', $general, $staffToken, [200])['compte']['peutInviter'],
        'Revocation did not take effect immediately for the existing JWT.');
    $directoryKernel = new Kernel('test', true);
    $directoryKernel->boot();
    $directoryConnection = $directoryKernel->getContainer()->get('doctrine')->getConnection();
    $audit = $directoryConnection->fetchAllAssociative("SELECT event, changes, actor_id FROM commercial_event
        WHERE agency_id = ? AND event IN ('OWNER_INVITATIONS_GRANTED', 'OWNER_INVITATIONS_REVOKED') ORDER BY id", [$agencyId]);
    $expect(array_column($audit, 'event') === ['OWNER_INVITATIONS_GRANTED', 'OWNER_INVITATIONS_REVOKED']
        && json_decode($audit[0]['changes'], true) === ['userId' => $staff->getId(), 'before' => false, 'after' => true]
        && json_decode($audit[1]['changes'], true) === ['userId' => $staff->getId(), 'before' => true, 'after' => false]
        && (int) $audit[0]['actor_id'] > 0 && $audit[0]['actor_id'] === $audit[1]['actor_id'],
        'The existing audit must record each real permission transition, actor and target.');
    $directoryConnection->executeStatement(
        'UPDATE account_ticket SET expires_at = ? WHERE digest = ?', ['2000-01-01 00:00:00', hash('sha256', basename($expiredActivation))]);
    $directoryKernel->shutdown();
    $expect(str_contains($browser('GET', $expiredActivation, 200), 'expiré'), 'Expired activation link accepted.');
    $staffDirectory = $request('GET', '/api/conciergerie/me/contacts', $staffToken, [200]);
    $pendingContact = array_values(array_filter($staffDirectory['proprietaires'], static fn ($row) => $row['id'] === $pendingId))[0] ?? [];
    $expect($pendingContact['statut'] === 'PENDING' && $pendingContact['activable']
        && $pendingContact['nombreAppartements'] === 1, 'Staff must see the pending owner with an apartment count.');
    $foreignDirectory = $request('GET', '/api/conciergerie/me/contacts', $foreignToken, [200]);
    $expect(!in_array($pendingId, array_column($foreignDirectory['proprietaires'], 'id'), true),
        'A foreign concierge must not see a pending owner.');
    $ownerDirectory = $request('GET', '/api/conciergerie/me/contacts', $tokenA, [200]);
    $expect($ownerDirectory['proprietaires'] === [] && array_column($ownerDirectory['concierges'], 'email') === ['office@example.test'],
        'Owner directory must show only professional contact details of active staff.');
    $expect(!str_contains(json_encode($ownerDirectory, JSON_THROW_ON_ERROR), 'teststaff@example.test'),
        'Owner directory exposed a login email.');
    $expect($request('PATCH', $contactPath, $staffToken, [200], ['professionalEmail' => ' '])
        === ['professionalEmail' => null, 'professionalPhone' => $published['professionalPhone']],
        'Omitting the phone in a PATCH must retain it.');
    $clearedEmail = $request('GET', '/api/conciergerie/me/contacts', $tokenA, [200])['concierges'][0];
    $expect($clearedEmail['email'] === null && $clearedEmail['telephone'] === $published['professionalPhone'],
        'Removing a professional email must update the directory without removing the phone.');
    $request('PATCH', $contactPath, $staffToken, [200], ['professionalPhone' => '']);
    $staffContact = $request('GET', '/api/conciergerie/me/contacts', $tokenA, [200])['concierges'][0];
    $expect($staffContact['telephone'] === null, 'Removing a professional phone must withdraw it from the directory.');
    $browser('POST', $invitePath, 303, $grant);
    $agencyView = $request('GET', '/api/conciergerie/me', $tokenA, [200]);
    $expect($agencyView['id'] === $ownerA->getUser()->getConciergerie()->getId()
        && !array_key_exists('codeSynchro', $agencyView) && !array_key_exists('billingEmail', $agencyView)
        && !$agencyView['compte']['peutInviter'], 'Directory metadata exposed administrative fields or permissions.');
    $linkHeaders = ['REMOTE_ADDR' => '2001:db8:1100::1'];
    $accepted = $request('POST', '/api/account-links/activate', null, [202], ['email' => 'unknown-owner@example.test'], $linkHeaders);
    $expect($mailLink === null, 'Unknown addresses should not get an activation link.');
    $request('POST', '/api/account-links/verify', null, [202], $pendingAddress, $linkHeaders);
    $expect($mailLink === null, 'A precreated owner must not bypass activation with an ordinary verification link.');
    $expect($request('POST', '/api/account-links/activate', null, [202], $pendingAddress, $linkHeaders) === $accepted,
        'Public activation response must not disclose email existence.');
    $activation = $mailLink;
    $expect(is_string($activation), 'Public activation for a pending owner must issue a link.');
    $expect(str_contains($confirmLink($activation, ['password' => 'fixture-password', 'confirm' => 'different-password']),
        'deux fois'), 'Activation must validate password confirmation.');
    $expect(str_contains($confirmLink($activation, ['password' => 'fixture-password', 'confirm' => 'fixture-password']),
        'L’opération a réussi'), 'A valid owner activation must set the password.');
    $expect(str_contains($browser('GET', $activation, 200), 'déjà été utilisé'), 'Activation link can be reused.');
    $activeOwnerToken = $login($pendingAddress['email']);
    $activeProfile = $request('GET', '/api/me', $activeOwnerToken, [200]);
    $expect($activeProfile['proprietaire']['id'] === $pendingId, 'Owner activation changed the business ID.');
    $request('GET', '/api/appartements/'.$pendingApartment['id'], $activeOwnerToken, [200]);
    $request('GET', '/api/locations/'.$pendingBooking['id'], $activeOwnerToken, [200]);
    $request('GET', '/api/appartements/'.$pendingApartment['id'], $tokenA, [404]);
    $request('POST', $pendingIri.'/invitation', $staffToken, [404]);

    $browserIp = $testIp;
    $registration = ['email' => 'new.staff+'.bin2hex(random_bytes(6)).'@example.test', 'password' => 'fixture-password',
        'prenom' => 'Prénom', 'nom' => 'Fictif', 'telephone' => '0102030405', 'codeSynchro' => 'FOUNDER-FIXTURE'];
    $request('POST', '/api/register', null, [201], $registration);
    $verification = $mailLink;
    $loginError = $request('POST', '/api/login_check', null, [401],
        ['email' => $registration['email'], 'password' => $registration['password']]);
    $expect(($loginError['message'] ?? null) === 'EMAIL_VERIFICATION_REQUIRED', 'Android must be able to identify pending verification.');
    $nextRegistration = array_replace($registration, ['email' => 'overflow@example.test']);
    $expect($request('POST', '/api/register', null, [409], $nextRegistration)['error'] === 'concierge_quota_reached',
        'Unconfirmed signup must reserve the last place for 24 hours.');
    $expiryKernel = new Kernel('test', true);
    $expiryKernel->boot();
    $expiryKernel->getContainer()->get('doctrine')->getConnection()->executeStatement(
        'UPDATE account_ticket SET expires_at = ? WHERE digest = ?', ['2000-01-01 00:00:00', hash('sha256', basename($verification))]);
    $expiryKernel->shutdown();
    $expect(str_contains($browser('GET', $verification, 200), 'expiré'), 'Expired verification links must be refused.');
    $generic = $request('POST', '/api/account-links/verify', null, [202], ['email' => 'absent@example.test']);
    $expect($mailLink === null, 'Unknown addresses must not receive a verification email.');
    $expect($request('POST', '/api/account-links/verify', null, [202], ['email' => $registration['email']]) === $generic,
        'Resend responses must be indistinguishable.');
    $verification = $mailLink;
    $expect(str_contains($confirmLink($verification), 'L’opération a réussi'), 'The replacement verification link did not confirm the email.');
    $expect(str_contains($browser('GET', $verification, 200), 'déjà été utilisé'), 'Confirmation link still active.');
    $founderKernel = new Kernel('test', true);
    $founderKernel->boot();
    $founderEm = $founderKernel->getContainer()->get('doctrine')->getManager();
    $founder = $founderEm->getRepository(Conciergerie::class)->findOneBy(['codeSynchro' => 'FOUNDER-FIXTURE']);
    $expect($founder->monthlyCents === 0 && $founder->trialEndsOn === null, 'Founder terms must remain free and ongoing.');
    $founderId = $founder->getId();
    if ($postgres !== null) {
        $founder->staffLimit = 2;
        $founderEm->flush();
        $signup = ['method' => 'POST', 'path' => '/api/register', 'token' => null, 'headers' => []];
        $expect($race([
            $signup + ['payload' => array_replace($registration, ['email' => 'race-a@example.test'])],
            $signup + ['payload' => array_replace($registration, ['email' => 'race-b@example.test'])],
        ]) === [201, 409], 'Two concurrent signups cannot take the last place.');
    }
    $founderKernel->shutdown();
    $newStaffToken = $login($registration['email']);
    $request('POST', '/api/account-links/reset', null, [202], ['email' => $registration['email']]);
    $reset = $mailLink;
    $expect(str_contains($confirmLink($reset, ['password' => 'fixture-reset-password', 'confirm' => 'fixture-reset-password']),
        'L’opération a réussi'), 'The reset link did not change the password.');
    $request('GET', '/api/me', $newStaffToken, [401]);
    for ($i = 0; $i < 9; ++$i) {
        $request('POST', '/api/account-links/reset', null, [202], ['email' => 'absent@example.test']);
    }
    $expect($request('POST', '/api/account-links/reset', null, [202], ['email' => $registration['email']]) === $generic
        && $mailLink === null, 'An exhausted request limit must not send email or reveal the account.');
    $staffSession = $request('POST', '/api/login_check', null, [200], ['email' => $registration['email'], 'password' => 'fixture-reset-password']);
    $founderPage = '/admin/agencies/'.$founderId;
    $founderForm = $csrf($browser('GET', $founderPage, 200));
    $founderFields = array_replace($agencyFields, ['_token' => $founderForm, 'code_mode' => 'generate', 'state' => 'SUSPENDED']);
    $browser('POST', $founderPage, 303, $founderFields);
    $request('GET', '/api/me', $staffSession['token'], [401]);
    $request('POST', '/api/token/refresh', null, [401], ['refreshToken' => $staffSession['refreshToken']]);
    $request('POST', '/api/login_check', null, [401], ['email' => $registration['email'], 'password' => 'fixture-reset-password']);
    $request('POST', '/api/register', null, [404], $nextRegistration);
    $browser('POST', $founderPage, 303, array_replace($founderFields, ['state' => 'ACTIVE', 'code_mode' => 'keep']));
    $request('POST', '/api/login_check', null, [200], ['email' => $registration['email'], 'password' => 'fixture-reset-password']);
    $profilePath = '/api/me/profile';
    $passwordPath = '/api/me/password';
    $request('PATCH', $profilePath, null, [401], ['nom' => 'Unauthenticated']);
    $request('PATCH', $profilePath, $staffToken, [400], ['typeUser' => 'PROPRIETAIRE']);
    $request('PATCH', $profilePath, $staffToken, [403], ['nom' => 'Forbidden', 'couleur' => '#AABBCC']);
    $staffProfile = $request('GET', '/api/me', $staffToken, [200]);
    $expect($staffProfile['nom'] === 'Staff' && ($staffProfile['proprietaire'] ?? null) === null,
        'The owner-only color check must prevent partial updates for a concierge.');
    $request('PATCH', $profilePath, $tokenA, [422], ['couleur' => 'not-a-color']);
    $ownerProfile = $request('PATCH', $profilePath, $tokenA, [200], [
        'prenom' => 'Updated', 'telephone' => '0102030405', 'couleur' => '#a1b2c3',
    ]);
    $expect($ownerProfile['prenom'] === 'Updated' && $ownerProfile['telephone'] === '0102030405'
        && $ownerProfile['proprietaire']['couleur'] === '#A1B2C3' && !array_key_exists('password', $ownerProfile),
        'The owner must receive the updated profile without credentials.');
    $request('PATCH', $profilePath, $tokenA, [422], ['email' => 'owner-updated@example.test']);
    $request('PATCH', $profilePath, $tokenA, [409], [
        'email' => 'testb@example.test', 'currentPassword' => 'fixture-password',
    ]);
    $tokens = $request('POST', '/api/login_check', null, [200], [
        'email' => 'testa@example.test', 'password' => 'fixture-password',
    ]);
    $updatedProfile = $request('PATCH', $profilePath, $tokenA, [202], [
        'email' => 'owner-updated@example.test', 'currentPassword' => 'fixture-password',
    ]);
    $expect($updatedProfile['email'] === 'testa@example.test', 'The existing verified address must stay active.');
    $expect(str_contains($confirmLink($mailLink), 'L’opération a réussi'), 'The new address was not confirmed.');
    $request('POST', '/api/login_check', null, [401], [
        'email' => 'testa@example.test', 'password' => 'fixture-password',
    ]);
    $request('PATCH', $profilePath, $tokenB, [202], [
        'email' => 'testa@example.test', 'currentPassword' => 'fixture-password',
    ]);
    $expect(str_contains($confirmLink($mailLink), 'L’opération a réussi'), 'The released email was not confirmed by its new owner.');
    $refreshed = $request('POST', '/api/token/refresh', null, [200], ['refreshToken' => $tokens['refreshToken']]);
    foreach ([$tokenA, $refreshed['token']] as $token) {
        $profile = $request('GET', '/api/me', $token, [200]);
        $expect($profile['id'] === $ownerProfile['id'] && $profile['email'] === 'owner-updated@example.test',
            'Existing tokens must stay bound to the same account after the old email is reused.');
    }
    $request('POST', $passwordPath, $tokenA, [422], [
        'currentPassword' => 'wrong-password', 'newPassword' => 'changed-fixture-password',
    ]);
    $request('POST', $passwordPath, $tokenA, [422], [
        'currentPassword' => 'fixture-password', 'newPassword' => 'short',
    ]);
    $request('POST', $passwordPath, $tokenA, [204], [
        'currentPassword' => 'fixture-password', 'newPassword' => 'changed-fixture-password',
    ]);
    $request('GET', '/api/me', $tokenA, [401]);
    $request('POST', '/api/token/refresh', null, [401], ['refreshToken' => $tokens['refreshToken']]);
    $request('POST', '/api/login_check', null, [401], [
        'email' => 'owner-updated@example.test', 'password' => 'fixture-password',
    ]);
    $newTokens = $request('POST', '/api/login_check', null, [200], [
        'email' => 'owner-updated@example.test', 'password' => 'changed-fixture-password',
    ]);
    $request('GET', '/api/me', $newTokens['token'], [200]);
    $request('GET', '/api/me', $tokenB, [200]);
    $configureLimits = static function (array $vars) use (&$settings): void {
        foreach ($vars as $name => $value) {
            $settings[$name] = $_ENV[$name] = $_SERVER[$name] = $value;
        }
        $test = new Kernel('test', true);
        $test->boot();
        $test->getContainer()->get('test.service_container')->get('cache.api_traffic')->clear();
        $test->shutdown();
    };
    $configureLimits(['API_USER_BURST' => '1', 'API_USER_PER_SECOND' => '1', 'API_USER_REFILL_INTERVAL' => '4 seconds']);
    $request('GET', '/api/me', $newTokens['token'], [200]);
    $refreshed = $request('POST', '/api/token/refresh', null, [200], ['refreshToken' => $newTokens['refreshToken']]);
    $limited = $request('GET', '/api/me', $refreshed['token'], [429]);
    $expect($limited === ['code' => 'rate_limited'] && ($retryAfter ?? 0) >= 1,
        'A refreshed JWT must share the same user bucket and supply Retry-After.');
    $request('GET', '/api/me', $staffToken, [200]);
    usleep(4_100_000);
    $request('GET', '/api/me', $refreshed['token'], [200]);

    $configureLimits(['API_USER_BURST' => '40', 'API_AGENCY_BURST' => '2', 'API_AGENCY_PER_SECOND' => '1', 'API_AGENCY_REFILL_INTERVAL' => '5 seconds']);
    $request('GET', '/api/me', $refreshed['token'], [200]);
    $request('GET', '/api/me', $staffToken, [200]);
    $blocked = $key(200);
    $request('POST', '/api/appartements', $refreshed['token'], [429], $apartmentCreate + ['proprietaire' => $ownIri], $blocked);
    $request('GET', '/api/me', $tokenB, [200]);
    $verifyQuota = new Kernel('test', true);
    $verifyQuota->boot();
    $db = $verifyQuota->getContainer()->get('doctrine')->getConnection();
    $expect((int) $db->fetchOne('SELECT COUNT(*) FROM offline_receipt WHERE operation_id = ?', [$blocked['HTTP_IDEMPOTENCY_KEY']]) === 0,
        'The application limit must run before creating a receipt.');
    $verifyQuota->shutdown();
    if ($postgres !== null) {
        $configureLimits(['API_AGENCY_REFILL_INTERVAL' => '1 minute']);
        $probe = ['method' => 'GET', 'path' => '/api/me', 'token' => $staffToken, 'payload' => null, 'headers' => []];
        $concurrent = $race(array_fill(0, 6, $probe));
        $expect($concurrent === [200, 200, 429, 429, 429, 429],
            'Separate PHP processes must share the same rate-limit store.');
    }

    $configureLimits(['API_LOGIN_ATTEMPTS' => '5', 'API_REFRESH_PER_SESSION' => '2']);
    $credentials = ['email' => 'owner-updated@example.test', 'password' => 'invalid-password'];
    for ($i = 0; $i < 5; ++$i) {
        $request('POST', '/api/login_check', null, [401], $credentials, ['HTTP_X_FORWARDED_FOR' => '192.0.2.'.($i + 1)]);
    }
    $request('POST', '/api/login_check', null, [429], $credentials, ['HTTP_X_FORWARDED_FOR' => '192.0.2.250']);
    $request('POST', '/api/login_check', null, [200],
        ['email' => $credentials['email'], 'password' => 'changed-fixture-password'], ['REMOTE_ADDR' => '2001:db8:ffff::1']);
    $refreshPayload = ['refreshToken' => $newTokens['refreshToken']];
    $request('POST', '/api/token/refresh', null, [200], $refreshPayload);
    $request('POST', '/api/token/refresh', null, [200], $refreshPayload);
    $request('POST', '/api/token/refresh', null, [429], $refreshPayload);
    $request('POST', '/api/token/refresh?'.http_build_query($refreshPayload), null, [429]);
    $expect(($retryAfter ?? 0) >= 1, 'Refresh throttling must return actionable Retry-After.');

    $otherIp = ['REMOTE_ADDR' => '2001:db8:ffff::2'];
    for ($i = 0; $i < 12; ++$i) {
        $request('POST', '/api/register', null, [422], [], $otherIp);
    }
    $limited = $request('POST', '/api/register', null, [429], [], $otherIp);
    $expect($limited === ['error' => 'try_later'] && ($retryAfter ?? 0) >= 1,
        'The existing registration quota must supply Retry-After without changing the response body.');

    echo "$checks checks passed on disposable ".($postgres === null ? 'SQLite' : 'PostgreSQL')." data.\n";
} finally {
    foreach (glob($directory.'/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($directory);
}

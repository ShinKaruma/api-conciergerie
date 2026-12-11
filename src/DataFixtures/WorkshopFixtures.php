<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Appartement;
use App\Entity\Concierge;
use App\Entity\Conciergerie;
use App\Entity\Locataire;
use App\Entity\Location;
use App\Entity\LocationService;
use App\Entity\Proprietaire;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\TypeTarification;
use App\Enum\StatutPrestation;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class WorkshopFixtures extends Fixture
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $password = getenv('WORKSHOP_FIXTURE_PASSWORD');
        if ($password === false || strlen($password) < 12) {
            throw new \RuntimeException('Set WORKSHOP_FIXTURE_PASSWORD (at least 12 characters).');
        }

        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        


        $colors = ['#3366CC', '#CC6633', '#339966'];
        $serial = 0;
        foreach (['A' => 3, 'B' => 2] as $group => $ownerCount) {
            $agency = (new Conciergerie())
                ->setNom('Conciergerie Test ' . $group)
                ->setCodeSynchro($group === 'A' ? 'TST01' : 'TST02');
            $manager->persist($agency);
            $services = [];

            foreach ([
                ['Accueil', TypeTarification::GRATUIT, 0, 30],
                ['Départ', TypeTarification::UNITE, 2500, 30],
                ['Ménage', TypeTarification::HORAIRE, 3000, 120],
                ['Kit de linge', TypeTarification::UNITE, 1500, 15],
                ['Intervention exceptionnelle',
                    TypeTarification::PERSONNALISE, null, null],
            ] as [$name, $type, $price, $duration]) {

                // Tarifs volontairement différents entre A et B.
                if ($group === 'B' && $price !== null && $price > 0) {
                    $price += 500;
                }

                $service = (new Service())
                    ->setConciergerie($agency)
                    ->setNom($name)
                    ->setTypeTarification($type)
                    ->setTarif($price)
                    ->setDureeEstimee($duration)
                    ->setActif(true);

                $manager->persist($service);
                $services[] = $service;
            }

            for ($i = 1; $i <= 2; ++$i) {
                $user = $this->user($agency, 'concierge' . $i . '.' . strtolower($group), 'CONCIERGE', $password);
                $manager->persist($user);
                $manager->persist((new Concierge())->setUser($user));
            }

            $apartments = [];
            for ($i = 1; $i <= $ownerCount; ++$i) {
                $user = $this->user($agency, 'proprietaire' . $i . '.' . strtolower($group), 'PROPRIETAIRE', $password);
                $manager->persist($user);
                $owner = (new Proprietaire())->setUser($user)->setCouleur($colors[$i - 1]);
                $manager->persist($owner);
                $count = $group === 'A' ? 2 : ($i === 1 ? 2 : 1);
                for ($j = 1; $j <= $count; ++$j) {
                    $apartment = (new Appartement())
                        ->setNom('Appartement Test ' . $group . '-' . $i . '-' . $j)
                        ->setLieu('Résidence fictive ' . $group)
                        ->setNumero($i . '0' . $j)
                        ->setCodeCle('0000')
                        ->setCodePorte('0000')
                        ->setNbKitDispo($j === 1 ? 0 : 4);
                    $owner->addAppartement($apartment);
                    $manager->persist($apartment);
                    $apartments[] = $apartment;
                }
            }

            // J-5/J-1, séjour actif, historique, futur, locataire facultatif.
            // Le dernier appartement de chaque groupe reste vide.
            $cases = $group === 'A' ? [
                [0, '+5 days', '+12 days', true],
                [1, '+1 day', '+4 days', true],
                [2, '-3 days', '+5 days', true],
                [3, '-5 days', '+1 day', true],
                [0, '-2 months -7 days', '-2 months', true],
                [1, '-4 months -7 days', '-4 months', false],
                [2, '-1 year -7 days', '-1 year', false],
                [4, '+20 days', '+27 days', false],
                [0, '+12 days', '+19 days', true],
            ] : [
                [0, '+1 day', '+8 days', true],
                [1, '-4 days', '+1 day', true],
                [0, '-2 months -7 days', '-2 months', false],
            ];
            foreach ($cases as [$index, $start, $end, $withTenant]) {
                // Séjours adjacents : une arrivée à 16h après un départ à 10h.
                $this->location($manager, $apartments[$index], $services,
                    $today->modify($start)->setTime(16, 0),
                    $today->modify($end)->setTime(10, 0),
                    $withTenant, ++$serial);
            }

            // Volume fixe, déterministe, sans chevauchement ni occupation de l'appartement vide.
            $target = $group === 'A' ? 40 : 15;
            for ($i = count($cases); $i < $target; ++$i) {
                $slot = $i - count($cases);
                $usable = count($apartments) - 1;
                $offset = 35 + intdiv($slot, $usable) * 10;
                $this->location($manager, $apartments[$slot % $usable], $services,
                    $today->modify("+$offset days")->setTime(16, 0),
                    $today->modify('+' . ($offset + 7) . ' days')->setTime(10, 0),
                    $slot % 4 !== 0, ++$serial);
            }
        }

        $manager->flush();
    }

    private function user(Conciergerie $agency, string $login, string $type, string $password): User
    {
        $user = (new User())
            ->setEmail($login . '@example.test')
            ->setNom('Test')
            ->setPrenom($login)
            ->setTelephone('0000000000')
            ->setType($type)
            ->setRoles(['ROLE_USER']);
        $agency->addUser($user);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        return $user;
    }

    /** @param list<Service> $services */
    private function location(
        ObjectManager $manager,
        Appartement $apartment,
        array $services,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        bool $withTenant,
        int $serial
    ): void {
        // Les champs Doctrine sont DATETIME_MUTABLE.
        $location = (new Location())
            ->setDateDebut(\DateTime::createFromImmutable($start))
            ->setDateFin(\DateTime::createFromImmutable($end));
        $apartment->addLocation($location);

        if ($withTenant) {
            $tenant = (new Locataire())
                ->setNom('Voyageur fictif')
                ->setPrenom('Test ' . $serial)
                ->setTelephone('0000000000');
            $location->setLocataire($tenant);
            $manager->persist($tenant);
        }

        $manager->persist($location);
        foreach ($services as $service) {
        $item = (new LocationService())
            ->setService($service)
            ->setQuantite(1)
            ->setNomServiceApplique($service->getNom())
            ->setTypeTarificationApplique(
                $service->getTypeTarification()
            )
            ->setTarifUnitaireApplique(
                $service->getTarif()
            )
            ->setStatut(StatutPrestation::PREVUE);

        $location->addService($item);
        $manager->persist($item);
        }   
    }
}

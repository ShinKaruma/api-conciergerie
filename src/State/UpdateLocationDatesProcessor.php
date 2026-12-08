<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Location;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class UpdateLocationDatesProcessor implements ProcessorInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): Location {
        if (!$data instanceof Location || !$data->getDateDebut() || !$data->getDateFin()) {
            throw new UnprocessableEntityHttpException('Les dates de location sont obligatoires.');
        }

        // Doctrine's DATETIME columns store wall-clock values in the server timezone.
        $timezone = new \DateTimeZone(date_default_timezone_get());
        $data->setDateDebut(\DateTime::createFromInterface($data->getDateDebut())->setTimezone($timezone));
        $data->setDateFin(\DateTime::createFromInterface($data->getDateFin())->setTimezone($timezone));
        $this->em->flush();

        return $data;
    }
}

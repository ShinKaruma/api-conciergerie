<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Location;
use App\Service\LocationSchedule;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class UpdateLocationDatesProcessor implements ProcessorInterface
{
    public function __construct(private readonly LocationSchedule $schedule)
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

        return $this->schedule->save($data);
    }
}

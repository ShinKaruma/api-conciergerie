<?php

namespace App\Dto;

use Symfony\Component\Serializer\Annotation\Groups;

class PlanningDayDto
{
    #[Groups(['planning:read'])]
    public string $date;

    /** @var list<PlanningEventDto> */
    #[Groups(['planning:read'])]
    public array $events = [];
}

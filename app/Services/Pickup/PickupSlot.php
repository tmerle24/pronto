<?php

namespace App\Services\Pickup;

use Carbon\CarbonImmutable;

final readonly class PickupSlot
{
    public function __construct(
        public CarbonImmutable $startsAt,
        public float $freeOvenUnits,
    ) {}

    public function hasRoomFor(float $ovenUnits): bool
    {
        return $ovenUnits <= $this->freeOvenUnits;
    }
}

<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Day of a pickup time for guests: "Heute", "Morgen" or e.g. "Fr, 4.12." */
final class PickupDayLabel
{
    public static function make(CarbonImmutable $day): string
    {
        if ($day->isToday()) {
            return __('Heute');
        }
        if ($day->isTomorrow()) {
            return __('Morgen');
        }

        // Carbon follows the app locale
        return $day->isoFormat('dd, D.M.');
    }
}

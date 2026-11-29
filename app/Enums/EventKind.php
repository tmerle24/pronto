<?php

namespace App\Enums;

enum EventKind: string implements Labelled
{
    // stand at a market, guests order on the spot
    case Market = 'market';
    // fixed address, guests pick a pickup time in advance
    case Pickup = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Market => 'Markt',
            self::Pickup => 'Abholung',
        };
    }
}

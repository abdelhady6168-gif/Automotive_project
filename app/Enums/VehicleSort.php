<?php

namespace App\Enums;

/**
 * The three ways a vehicle list can be ordered. The string values are what
 * appears in the URL, e.g. /vehicles?sort=power — matching the concept.
 */
enum VehicleSort: string
{
    case Curated = 'collection';
    case Manufacturer = 'manufacturer';
    case Power = 'power';

    /** Text shown in the sort dropdown. */
    public function label(): string
    {
        return match ($this) {
            self::Curated => 'Curated',
            self::Manufacturer => 'Manufacturer',
            self::Power => 'Power',
        };
    }
}

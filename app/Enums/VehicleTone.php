<?php

namespace App\Enums;

/**
 * The six editorial "tones" of a vehicle page (concept: toneStyles in
 * src/pages/VehiclePage.tsx). The value is what the vehicles.tone column
 * holds; each tone sets a background colour, the heading typeface and a label.
 */
enum VehicleTone: string
{
    case Luxury = 'luxury';
    case Precision = 'precision';
    case Hypercar = 'hypercar';
    case Muscle = 'muscle';
    case Track = 'track';
    case Utility = 'utility';

    /** Background of sections 01 and 04 (Tailwind classes, copied from the concept). */
    public function surfaceClass(): string
    {
        return match ($this) {
            self::Luxury => 'bg-green',
            self::Precision => 'bg-[#111315]',
            self::Hypercar => 'bg-[#0b1010]',
            self::Muscle => 'bg-[#160e0e]',
            self::Track => 'bg-[#101010]',
            self::Utility => 'bg-[#121311]',
        };
    }

    /** Typeface of the large model name in the hero. */
    public function titleClass(): string
    {
        return match ($this) {
            self::Luxury => 'font-serif font-normal',
            self::Muscle => 'font-display font-bold',
            default => 'font-display font-semibold',
        };
    }

    /** Eyebrow of section "01 / … A machine with a clear idea." */
    public function label(): string
    {
        return match ($this) {
            self::Luxury => 'Craft / Presence',
            self::Precision => 'Precision / Response',
            self::Hypercar => 'Innovation / Extremes',
            self::Muscle => 'Power / Character',
            self::Track => 'Aero / Control',
            self::Utility => 'Capability / Terrain',
        };
    }
}

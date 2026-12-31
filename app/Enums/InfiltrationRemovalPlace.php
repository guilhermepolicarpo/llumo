<?php

namespace App\Enums;

/**
 * Where an infiltration is removed, as older records asked. New records only tell whether this center schedules it.
 */
enum InfiltrationRemovalPlace: string
{
    case AtTheCenter = 'at_the_center';
    case AnotherCenter = 'another_center';
    case AtHome = 'at_home';

    /**
     * Get the display label for the place.
     */
    public function label(): string
    {
        return match ($this) {
            self::AtTheCenter => __('At this center'),
            self::AnotherCenter => __('At another center'),
            self::AtHome => __('At home'),
        };
    }
}

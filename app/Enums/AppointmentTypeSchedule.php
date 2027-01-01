<?php

namespace App\Enums;

/**
 * How a center tells on which days an appointment type takes place.
 */
enum AppointmentTypeSchedule: string
{
    case AnyDay = 'any_day';
    case Weekdays = 'weekdays';
    case Calendar = 'calendar';

    /**
     * Get the display label for the schedule.
     */
    public function label(): string
    {
        return match ($this) {
            self::AnyDay => __('Any day'),
            self::Weekdays => __('Weekdays'),
            self::Calendar => __('Calendar dates'),
        };
    }

    /**
     * Get the schedules as select options.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $schedule): array => ['value' => $schedule->value, 'label' => $schedule->label()],
            self::cases(),
        );
    }
}

<?php

namespace App\Enums;

enum SiteWorkerAttendanceStatus: string
{
    case Full  = 'full';
    case Half  = 'half';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Full   => 'Full Day',
            self::Half   => 'Half Day',
            self::Absent => 'Absent',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Full   => 'badge-soft-success',
            self::Half   => 'badge-soft-warning',
            self::Absent => 'badge-soft-danger',
        };
    }

    /** Fraction of a day's pay this status earns */
    public function payFraction(): float
    {
        return match ($this) {
            self::Full   => 1.0,
            self::Half   => 0.5,
            self::Absent => 0.0,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $c): array => [$c->value => $c->label()])
            ->all();
    }
}

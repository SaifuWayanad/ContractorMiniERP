<?php

namespace App\Enums;

enum SiteWorkerPaymentStatus: string
{
    case Pending = 'pending';
    case Paid    = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Paid    => 'Paid',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-soft-warning',
            self::Paid    => 'badge-soft-success',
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

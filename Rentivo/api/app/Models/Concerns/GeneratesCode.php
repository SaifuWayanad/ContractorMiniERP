<?php

namespace App\Models\Concerns;

use App\Services\NumberingService;

/**
 * Fills a blank `code` with the next number from the model's sequence (e.g. PRD-001) on create.
 *
 * Using models declare `protected static string $codeModule` and `protected static string $codePrefix`.
 */
trait GeneratesCode
{
    protected static function bootGeneratesCode(): void
    {
        static::creating(function (self $model): void {
            if (blank($model->code)) {
                $model->code = app(NumberingService::class)->nextCode(static::$codeModule, static::$codePrefix, $model->getTable());
            }
        });
    }
}

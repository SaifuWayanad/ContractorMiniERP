<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPrice extends Model
{
    protected $fillable = [
        'product_id',
        'pricing_scenario_id',
        'minimum_rental_days',
        'minimum_rental_amount',
        'addon_amount_per_day',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'minimum_rental_days' => 'decimal:2',
            'minimum_rental_amount' => 'decimal:2',
            'addon_amount_per_day' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(PricingScenario::class, 'pricing_scenario_id');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use GeneratesCode;

    protected static string $codeModule = 'LOCATION_CODE';

    protected static string $codePrefix = 'LOC-';

    protected $fillable = [
        'code',
        'name',
        'location_type',
        'address',
        'contact_person',
        'phone',
        'email',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'location_id')
            ->where('location_type', 'WAREHOUSE');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class, 'source_location_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

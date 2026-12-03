<?php

namespace App\Models;

use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use GeneratesCode;

    protected static string $codeModule = 'PROJECT_CODE';

    protected static string $codePrefix = 'PRJ-';

    protected $fillable = [
        'customer_id',
        'code',
        'name',
        'site_address',
        'contact_person',
        'contact_phone',
        'start_date',
        'expected_end_date',
        'actual_closure_date',
        'status',
        'default_location_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * Relations that count as transactions: once any of these exist the project cannot be deleted.
     *
     * @var array<int, string>
     */
    public const TRANSACTION_RELATIONS = [
        'dispatches', 'equipmentReturns', 'transfersOut', 'transfersIn',
        'invoices', 'losses', 'damages', 'projectClosure',
    ];

    public function hasTransactions(): bool
    {
        foreach (self::TRANSACTION_RELATIONS as $relation) {
            if ($this->{$relation}()->exists()) {
                return true;
            }
        }

        return false;
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'actual_closure_date' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function defaultLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'default_location_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    public function equipmentReturns(): HasMany
    {
        return $this->hasMany(EquipmentReturn::class);
    }

    public function transfersOut(): HasMany
    {
        return $this->hasMany(Transfer::class, 'from_project_id');
    }

    public function transfersIn(): HasMany
    {
        return $this->hasMany(Transfer::class, 'to_project_id');
    }

    public function rentalPeriods(): HasMany
    {
        return $this->hasMany(RentalPeriod::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function losses(): HasMany
    {
        return $this->hasMany(Loss::class);
    }

    public function damages(): HasMany
    {
        return $this->hasMany(Damage::class);
    }

    public function projectClosure(): HasOne
    {
        return $this->hasOne(ProjectClosure::class);
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'location_id')
            ->where('location_type', 'PROJECT');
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

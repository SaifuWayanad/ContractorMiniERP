<?php

namespace App\Models;

use App\Models\Concerns\Verifiable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Dispatch extends Model
{
    use Verifiable;

    protected $fillable = [
        'dispatch_number',
        'customer_id',
        'project_id',
        'source_location_id',
        'dispatch_date',
        'vehicle_id',
        'operator_id',
        'vehicle_number',
        'operator_name',
        'operator_phone',
        'status',
        'remarks',
        'created_by',
        'approved_by',
        'posted_by',
        'approved_at',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'dispatch_date' => 'date',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function dispatchDetails(): HasMany
    {
        return $this->hasMany(DispatchDetail::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** The advance received with this dispatch (a receipt kept as the customer's credit). */
    public function advancePayment(): HasOne
    {
        return $this->hasOne(Payment::class)->where('status', 'POSTED');
    }
}

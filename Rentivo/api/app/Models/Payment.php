<?php

namespace App\Models;

use App\Models\Concerns\Verifiable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use Verifiable;

    protected $fillable = [
        'receipt_number',
        'customer_id',
        'project_id',
        'dispatch_id',
        'return_id',
        'payment_date',
        'payment_method',
        'reference_number',
        'amount',
        'allocated_amount',
        'status',
        'notes',
        'received_by',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'posted_at' => 'datetime',
        ];
    }

    /** The dispatch this advance was taken with, if any. */
    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    /** The return this payment was collected on, if any. */
    public function equipmentReturn(): BelongsTo
    {
        return $this->belongsTo(EquipmentReturn::class, 'return_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}

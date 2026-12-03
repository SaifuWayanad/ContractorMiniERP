<?php

namespace App\Models;

use App\Enums\SiteWorkerPaymentStatus;
use App\Models\Concerns\BelongsToContractor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'site_worker_id', 'project_id',
    'period_start', 'period_end',
    'full_days', 'half_days', 'absent_days',
    'daily_rate', 'total_amount',
    'status', 'payment_date', 'payment_method', 'reference_number', 'notes',
])]
class SiteWorkerPayment extends Model
{
    use BelongsToContractor;

    protected function casts(): array
    {
        return [
            'status'        => SiteWorkerPaymentStatus::class,
            'period_start'  => 'date',
            'period_end'    => 'date',
            'payment_date'  => 'date',
            'daily_rate'    => 'decimal:2',
            'total_amount'  => 'decimal:2',
            'full_days'     => 'integer',
            'half_days'     => 'integer',
            'absent_days'   => 'integer',
        ];
    }

    /** @return BelongsTo<SiteWorker, $this> */
    public function siteWorker(): BelongsTo
    {
        return $this->belongsTo(SiteWorker::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function payableDays(): float
    {
        return $this->full_days + ($this->half_days * 0.5);
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('d M') . ' – ' . $this->period_end->format('d M Y');
    }
}

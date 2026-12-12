<?php

namespace App\Models;

use App\Enums\SiteWorkerAttendanceStatus;
use App\Models\Concerns\BelongsToContractor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_worker_id', 'project_id', 'date', 'status', 'units', 'daily_rate_snapshot', 'notes',
           'morning_start', 'morning_end', 'evening_start', 'evening_end'])]
class SiteWorkerAttendance extends Model
{
    use BelongsToContractor;

    protected function casts(): array
    {
        return [
            'date'                 => 'date',
            'status'               => SiteWorkerAttendanceStatus::class,
            'units'                => 'decimal:2',
            'daily_rate_snapshot'  => 'decimal:2',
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

    /** Day-units worked: uses the numeric units field, falls back to status enum fraction. */
    public function effectiveUnits(): float
    {
        if ($this->units !== null) {
            return (float) $this->units;
        }
        return $this->status?->payFraction() ?? 0.0;
    }

    /** Amount payable for this single attendance record */
    public function payableAmount(): float
    {
        $rate = (float) ($this->daily_rate_snapshot ?? $this->siteWorker?->daily_rate ?? 0);
        return round($this->effectiveUnits() * $rate, 2);
    }
}

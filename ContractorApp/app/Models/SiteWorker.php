<?php

namespace App\Models;

use App\Models\Concerns\BelongsToContractor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'name', 'phone', 'daily_rate', 'trade', 'status', 'notes'])]
class SiteWorker extends Model
{
    use BelongsToContractor;

    protected function casts(): array
    {
        return [
            'daily_rate' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return HasMany<SiteWorkerAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(SiteWorkerAttendance::class);
    }

    /** @return HasMany<SiteWorkerPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SiteWorkerPayment::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Calculate payable days (full days + 0.5 × half days) for a date range
     * based on attendance records. Returns array with breakdown.
     *
     * @return array{full: int, half: int, absent: int, payable_days: float, total_amount: float}
     */
    public function attendanceSummary(string $from, string $to): array
    {
        $rows = $this->attendances()
            ->whereBetween('date', [$from, $to])
            ->get();

        $payableDays = $rows->sum(fn ($r) => $r->effectiveUnits());

        return [
            'full'          => $rows->filter(fn ($r) => $r->effectiveUnits() >= 1)->count(),
            'half'          => $rows->filter(fn ($r) => $r->effectiveUnits() > 0 && $r->effectiveUnits() < 1)->count(),
            'absent'        => $rows->filter(fn ($r) => $r->effectiveUnits() == 0)->count(),
            'payable_days'  => $payableDays,
            'total_amount'  => round($payableDays * (float) $this->daily_rate, 2),
        ];
    }
}

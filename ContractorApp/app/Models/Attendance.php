<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\BelongsToContractor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'date', 'morning_status', 'evening_status', 'start_time', 'end_time', 'total_minutes', 'notes'])]
class Attendance extends Model
{
    use BelongsToContractor;

    protected function casts(): array
    {
        return [
            'morning_status' => AttendanceStatus::class,
            'evening_status' => AttendanceStatus::class,
            'date'           => 'date',
            'total_minutes'  => 'integer',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** Computed working hours string, e.g. "7h 30m" */
    public function workingHoursLabel(): string
    {
        if ($this->total_minutes === null) {
            return '—';
        }
        $h = intdiv($this->total_minutes, 60);
        $m = $this->total_minutes % 60;
        return $m > 0 ? "{$h}h {$m}m" : "{$h}h";
    }

    /** Recalculate total_minutes from start_time and end_time strings (HH:MM) */
    public function recalculateMinutes(): void
    {
        if ($this->start_time && $this->end_time) {
            [$sh, $sm] = explode(':', $this->start_time);
            [$eh, $em] = explode(':', $this->end_time);
            $this->total_minutes = ((int)$eh * 60 + (int)$em) - ((int)$sh * 60 + (int)$sm);
            if ($this->total_minutes < 0) {
                $this->total_minutes = null;
            }
        } else {
            $this->total_minutes = null;
        }
    }
}

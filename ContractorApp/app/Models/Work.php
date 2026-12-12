<?php

namespace App\Models;

use App\Enums\WorkPriority;
use App\Enums\WorkStatus;
use App\Models\Concerns\BelongsToContractor;
use App\Models\Concerns\LogsActivity;
use Database\Factories\WorkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'priority', 'status', 'start_date', 'due_date', 'amount'])]
class Work extends Model
{
    /** @use HasFactory<WorkFactory> */
    use BelongsToContractor, HasFactory, LogsActivity, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkStatus::class,
            'priority' => WorkPriority::class,
            'start_date' => 'date',
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Work $work): void {
            if ($work->isDirty('status') && ! $work->isDirty('custom_status')) {
                $work->custom_status = null;
            }

            if ($work->isDirty('status')) {
                $work->completed_at = $work->status === WorkStatus::Completed ? now() : null;
            }
        });
    }

    /** @return HasMany<WorkPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(WorkPayment::class);
    }

    /** @return HasMany<WorkDailyWorker, $this> */
    public function dailyWorkers(): HasMany
    {
        return $this->hasMany(WorkDailyWorker::class);
    }

    /** @return HasMany<WorkWorker, $this> */
    public function workers(): HasMany
    {
        return $this->hasMany(WorkWorker::class);
    }

    /** @return HasMany<ProjectPayment, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(ProjectPayment::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'work_employees');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like): void {
            $query->where('title', 'like', $like)
                ->orWhere('description', 'like', $like);
        });
    }

    /**
     * Work that still needs doing (pending, in progress or on hold).
     */
    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->whereIn('status', WorkStatus::open());
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && $this->due_date->isPast()
            && ! $this->due_date->isToday()
            && in_array($this->status, WorkStatus::open(), true);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function reassignments(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'entity_id')
            ->where('entity_type', 'work')
            ->where('action', 'reassigned')
            ->latest('id');
    }

    public function statusLabel(): string
    {
        return $this->custom_status ?? $this->status->label();
    }

    public function statusBadgeClass(): string
    {
        return $this->custom_status ? 'badge-soft-primary' : $this->status->badgeClass();
    }

    public function activityLabel(): string
    {
        return $this->title;
    }
}

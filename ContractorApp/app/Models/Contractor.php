<?php

namespace App\Models;

use App\Enums\ContractorStatus;
use App\Models\Concerns\LogsActivity;
use Database\Factories\ContractorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'company_name', 'contact_person', 'email', 'phone', 'alternate_phone',
    'address', 'city', 'state', 'country', 'postal_code',
    'website', 'tax_number', 'license_number', 'employee_portal_sections',
])]
class Contractor extends Model
{
    /** @use HasFactory<ContractorFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected static function booted(): void
    {
        static::created(fn (Contractor $contractor) => WorkType::seedDefaults($contractor->id));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /** All sections the employee portal can expose, keyed by slug. */
    public const PORTAL_SECTIONS = [
        'dashboard' => ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'description' => 'Overview and summary stats'],
        'site_projects' => ['label' => 'Site Projects', 'icon' => 'bi-cone-striped', 'description' => 'View assigned site projects'],
        'office_projects' => ['label' => 'Office Projects', 'icon' => 'bi-building-fill', 'description' => 'View assigned office projects'],
        'works' => ['label' => 'Works', 'icon' => 'bi-list-check', 'description' => 'View and update assigned works'],
        'work_updates' => ['label' => 'Work Updates Report', 'icon' => 'bi-clipboard2-check', 'description' => 'Report of their own works'],
        'employee_expenses' => ['label' => 'Employee Expenses', 'icon' => 'bi-wallet2', 'description' => 'Submit and track out-of-pocket expenses'],
        'site_workers' => ['label' => 'Site Workers', 'icon' => 'bi-hammer', 'description' => 'View the site worker list, including wages'],
        'site_worker_attendance' => ['label' => 'Site Workers Attendance', 'icon' => 'bi-calendar2-check', 'description' => 'View site worker attendance'],
        'attendance' => ['label' => 'Attendance', 'icon' => 'bi-calendar-check', 'description' => 'View own attendance records'],
    ];

    protected function casts(): array
    {
        return [
            'status'                   => ContractorStatus::class,
            'employee_portal_sections' => 'array',
        ];
    }

    /**
     * Enabled portal section slugs. The older "projects" setting covers both project sections.
     *
     * @return list<string>
     */
    public function enabledPortalSections(): array
    {
        $saved = $this->employee_portal_sections ?? ['dashboard', 'projects', 'works'];

        if (in_array('projects', $saved, true)) {
            array_push($saved, 'office_projects', 'site_projects');
        }

        return array_values(array_intersect(array_keys(self::PORTAL_SECTIONS), [...$saved, 'dashboard']));
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * @return HasMany<ProjectLocation, $this>
     */
    public function projectLocations(): HasMany
    {
        return $this->hasMany(ProjectLocation::class);
    }

    /**
     * @return HasMany<Work, $this>
     */
    public function works(): HasMany
    {
        return $this->hasMany(Work::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like): void {
            $query->where('company_name', 'like', $like)
                ->orWhere('contact_person', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like);
        });
    }

    public function isActive(): bool
    {
        return $this->status === ContractorStatus::Active;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->company_name)))
            ->filter()
            ->take(2)
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }

    public function activityLabel(): string
    {
        return $this->company_name;
    }
}

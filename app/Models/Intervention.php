<?php

namespace App\Models;

use App\Enums\InterventionPriority;
use App\Enums\InterventionStatus;
use App\Exceptions\InvalidInterventionTransition;
use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'site_id', 'operator_id', 'title', 'description', 'scheduled_start', 'scheduled_end', 'actual_start', 'actual_end', 'first_started_at', 'last_ended_at', 'status', 'priority', 'notes', 'completion_notes', 'cancelled_at', 'cancellation_reason', 'total_work_seconds', 'total_operator_seconds', 'operators_started_count', 'operators_completed_count', 'open_attendances_count', 'recurring_series_id', 'recurrence_date', 'recurrence_key', 'is_recurrence_exception', 'recurrence_exception_reason', 'recurrence_generated_at', 'created_by', 'updated_by'])]
class Intervention extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function booted(): void
    {
        static::saving(function (Intervention $intervention): void {
            if ($intervention->scheduled_start && $intervention->scheduled_end && $intervention->scheduled_end->lessThanOrEqualTo($intervention->scheduled_start)) {
                throw new InvalidInterventionTransition('La fine programmata deve essere successiva all’inizio programmato.');
            }

            if ($intervention->actual_end && (! $intervention->actual_start || $intervention->actual_end->lessThanOrEqualTo($intervention->actual_start))) {
                throw new InvalidInterventionTransition('La fine effettiva deve essere successiva all’inizio effettivo.');
            }

            if ($intervention->exists && $intervention->isDirty('status')) {
                $from = InterventionStatus::from($intervention->getRawOriginal('status'));
                $allowed = match ($from) {
                    InterventionStatus::Scheduled => [InterventionStatus::InProgress, InterventionStatus::Cancelled],
                    InterventionStatus::InProgress => [InterventionStatus::Completed, InterventionStatus::Cancelled],
                    InterventionStatus::Completed, InterventionStatus::Cancelled => [],
                };

                if (! in_array($intervention->status, $allowed, true)) {
                    throw new InvalidInterventionTransition("Transizione da {$from->value} a {$intervention->status->value} non consentita.");
                }
            }
        });
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function leaderOperator(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'operator_id');
    }

    public function recurringSeries(): BelongsTo
    {
        return $this->belongsTo(RecurringInterventionSeries::class, 'recurring_series_id');
    }

    public function teamOperators(): BelongsToMany
    {
        return $this->belongsToMany(Operator::class, 'intervention_operator')->withPivot(['role', 'is_leader', 'assigned_at', 'notes'])->withTimestamps();
    }

    public function assignedOperators(): BelongsToMany
    {
        return $this->teamOperators();
    }

    public function teamMembers(): BelongsToMany
    {
        return $this->teamOperators()->wherePivot('is_leader', false);
    }

    public function teamLeader(): ?Operator
    {
        return $this->relationLoaded('teamOperators')
            ? $this->teamOperators->firstWhere('pivot.is_leader', true)
            : $this->teamOperators()->wherePivot('is_leader', true)->first();
    }

    public function isAssignedTo(Operator $operator): bool
    {
        return $this->operator_id === $operator->id || $this->teamOperators()->whereKey($operator->id)->exists();
    }

    public function teamSize(): int
    {
        return $this->relationLoaded('teamOperators') ? $this->teamOperators->count() : $this->teamOperators()->count();
    }

    public function getTeamSummaryAttribute(): string
    {
        $members = $this->relationLoaded('teamOperators') ? $this->teamOperators : $this->teamOperators()->get();
        $leader = $members->firstWhere('pivot.is_leader', true)?->name ?? $this->operator?->name;

        return $leader ? $leader.($members->count() > 1 ? ' + '.($members->count() - 1).' operatori' : '') : 'Non assegnato';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class, 'updated_by');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function scopeStatus(Builder $query, InterventionStatus|string $status): Builder
    {
        return $query->where('status', $status instanceof InterventionStatus ? $status->value : $status);
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('scheduled_start', today());
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('scheduled_start', '>=', now())->orderBy('scheduled_start');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [InterventionStatus::Scheduled->value, InterventionStatus::InProgress->value]);
    }

    public function scopeAssignedTo(Builder $query, Operator|int $operator): Builder
    {
        $id = $operator instanceof Operator ? $operator->id : $operator;

        return $query->where(fn (Builder $assigned) => $assigned->where('operator_id', $id)->orWhereHas('teamOperators', fn (Builder $team) => $team->where('operators.id', $id)));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->status(InterventionStatus::Scheduled)->where('scheduled_start', '<', now());
    }

    public function getScheduledDurationMinutesAttribute(): int
    {
        return (int) $this->scheduled_start->diffInMinutes($this->scheduled_end);
    }

    public function getActualDurationMinutesAttribute(): ?int
    {
        return $this->actual_start && $this->actual_end
            ? (int) $this->actual_start->diffInMinutes($this->actual_end)
            : null;
    }

    public function getTotalWorkMinutesAttribute(): float
    {
        return round($this->total_work_seconds / 60, 2);
    }

    public function getTotalOperatorMinutesAttribute(): float
    {
        return round($this->total_operator_seconds / 60, 2);
    }

    public function canStart(): bool
    {
        return $this->status === InterventionStatus::Scheduled;
    }

    public function canComplete(): bool
    {
        return $this->status === InterventionStatus::InProgress;
    }

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'actual_start' => 'datetime',
            'actual_end' => 'datetime',
            'first_started_at' => 'datetime',
            'last_ended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'total_work_seconds' => 'integer',
            'total_operator_seconds' => 'integer',
            'operators_started_count' => 'integer',
            'operators_completed_count' => 'integer',
            'open_attendances_count' => 'integer',
            'recurrence_date' => 'date',
            'is_recurrence_exception' => 'boolean',
            'recurrence_generated_at' => 'datetime',
            'status' => InterventionStatus::class,
            'priority' => InterventionPriority::class,
        ];
    }
}

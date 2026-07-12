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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'site_id', 'operator_id', 'title', 'description', 'scheduled_start', 'scheduled_end', 'actual_start', 'actual_end', 'status', 'priority', 'notes', 'completion_notes', 'cancelled_at', 'cancellation_reason', 'created_by', 'updated_by'])]
class Intervention extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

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
            'cancelled_at' => 'datetime',
            'status' => InterventionStatus::class,
            'priority' => InterventionPriority::class,
        ];
    }
}

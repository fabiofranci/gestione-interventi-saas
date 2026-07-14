<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

#[Fillable(['public_id', 'client_id', 'site_id', 'title', 'description', 'start_date', 'end_date', 'starts_at_time', 'ends_at_time', 'frequency', 'interval', 'weekdays', 'default_leader_operator_id', 'status', 'generation_horizon_days', 'last_generated_until', 'notes'])]
class RecurringInterventionSeries extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'recurring_intervention_series';

    protected static function booted(): void
    {
        static::saving(function (RecurringInterventionSeries $series): void {
            if ($series->frequency !== 'weekly') {
                throw ValidationException::withMessages(['frequency' => 'Per ora è supportata soltanto la frequenza settimanale.']);
            }
            if ($series->interval < 1 || $series->interval > 3) {
                throw ValidationException::withMessages(['interval' => 'L’intervallo deve essere compreso tra 1 e 3 settimane.']);
            }
            $weekdays = collect($series->weekdays)->map(fn ($day): int => (int) $day)->unique()->sort()->values();
            if ($weekdays->isEmpty() || $weekdays->contains(fn (int $day): bool => $day < 1 || $day > 7)) {
                throw ValidationException::withMessages(['weekdays' => 'Seleziona almeno un giorno ISO valido.']);
            }
            $series->weekdays = $weekdays->all();
            if ($series->end_date && $series->end_date->lt($series->start_date)) {
                throw ValidationException::withMessages(['end_date' => 'La data finale non può precedere quella iniziale.']);
            }
            if (CarbonImmutable::parse($series->ends_at_time)->lessThanOrEqualTo(CarbonImmutable::parse($series->starts_at_time))) {
                throw ValidationException::withMessages(['ends_at_time' => 'L’ora finale deve essere successiva a quella iniziale.']);
            }
            if ($series->site_id && Site::query()->whereKey($series->site_id)->where('client_id', $series->client_id)->doesntExist()) {
                throw ValidationException::withMessages(['site_id' => 'Il cantiere non appartiene al cliente selezionato.']);
            }
            if ($series->default_leader_operator_id && Operator::query()->active()->whereKey($series->default_leader_operator_id)->doesntExist()) {
                throw ValidationException::withMessages(['default_leader_operator_id' => 'Il caposquadra deve essere attivo.']);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function defaultLeader(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'default_leader_operator_id');
    }

    public function defaultOperators(): BelongsToMany
    {
        return $this->belongsToMany(Operator::class, 'recurring_intervention_operator')->withPivot(['role', 'is_leader'])->withTimestamps();
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(Intervention::class, 'recurring_series_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'weekdays' => 'array',
            'interval' => 'integer',
            'generation_horizon_days' => 'integer',
            'last_generated_until' => 'date',
        ];
    }
}

<?php

namespace App\Services;

use App\Enums\InterventionStatus;
use App\Exceptions\InvalidInterventionTransition;
use App\Models\Intervention;
use App\Models\TenantUser;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class InterventionService
{
    public function start(Intervention $intervention, ?TenantUser $user = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $user): Intervention {
            $intervention->refresh();

            if (! $intervention->canStart()) {
                throw new InvalidInterventionTransition('Solo un intervento programmato può essere avviato.');
            }

            $intervention->update([
                'status' => InterventionStatus::InProgress,
                'actual_start' => now(),
                'updated_by' => $user?->getKey(),
            ]);

            return $intervention->refresh();
        });
    }

    public function complete(Intervention $intervention, ?string $completionNotes = null, ?TenantUser $user = null, ?CarbonInterface $completedAt = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $completionNotes, $user, $completedAt): Intervention {
            $intervention->refresh();

            if (! $intervention->canComplete()) {
                throw new InvalidInterventionTransition('Solo un intervento in corso può essere completato.');
            }

            $completedAt ??= now();

            if ($intervention->actual_start && $completedAt->getTimestamp() <= $intervention->actual_start->getTimestamp()) {
                $completedAt = $intervention->actual_start->copy()->addSecond();
            }

            $intervention->update([
                'status' => InterventionStatus::Completed,
                'actual_end' => $completedAt,
                'completion_notes' => $completionNotes,
                'updated_by' => $user?->getKey(),
            ]);

            return $intervention->refresh();
        });
    }

    public function cancel(Intervention $intervention, string $reason, ?TenantUser $user = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $reason, $user): Intervention {
            $intervention->refresh();
            $reason = trim($reason);

            if ($reason === '') {
                throw new InvalidInterventionTransition('La motivazione dell’annullamento è obbligatoria.');
            }

            if (! in_array($intervention->status, [InterventionStatus::Scheduled, InterventionStatus::InProgress], true)) {
                throw new InvalidInterventionTransition('Un intervento completato o annullato non può essere annullato.');
            }

            $intervention->update([
                'status' => InterventionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'is_recurrence_exception' => $intervention->recurring_series_id ? true : $intervention->is_recurrence_exception,
                'recurrence_exception_reason' => $intervention->recurring_series_id ? ($intervention->recurrence_exception_reason ?: $reason) : null,
                'updated_by' => $user?->getKey(),
            ]);

            return $intervention->refresh();
        });
    }
}

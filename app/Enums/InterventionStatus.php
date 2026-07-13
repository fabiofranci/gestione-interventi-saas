<?php

namespace App\Enums;

enum InterventionStatus: string
{
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Programmato',
            self::InProgress => 'In corso',
            self::Completed => 'Completato',
            self::Cancelled => 'Annullato',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::InProgress => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return array{background: string, border: string, text: string} */
    public function calendarColors(): array
    {
        return match ($this) {
            self::Scheduled => ['background' => '#2563eb', 'border' => '#1d4ed8', 'text' => '#ffffff'],
            self::InProgress => ['background' => '#d97706', 'border' => '#b45309', 'text' => '#ffffff'],
            self::Completed => ['background' => '#15803d', 'border' => '#166534', 'text' => '#ffffff'],
            self::Cancelled => ['background' => '#64748b', 'border' => '#475569', 'text' => '#ffffff'],
        };
    }
}

<?php

namespace App\Enums;

enum VaccinationStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Overdue = 'overdue';
    case Missed = 'missed';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Upcoming',
            self::Completed => 'Done',
            self::Overdue => 'Overdue',
            self::Missed => 'Missed',
        };
    }
}

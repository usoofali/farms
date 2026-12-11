<?php

namespace App\Enums;

enum HealthRecordType: string
{
    case Medication = 'medication';
    case Treatment = 'treatment';
    case VetVisit = 'vet_visit';
    case Observation = 'observation';

    public function label(): string
    {
        return match ($this) {
            self::Medication => 'Drugs / Vitamins',
            self::Treatment => 'Treatment',
            self::VetVisit => 'Vet Visit',
            self::Observation => 'Health Note',
        };
    }
}

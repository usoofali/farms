<?php

namespace Database\Seeders;

use App\Enums\FarmStatus;
use App\Enums\PenStatus;
use App\Enums\PenType;
use App\Models\Farm;
use App\Models\Pen;
use Illuminate\Database\Seeder;

class FarmSeeder extends Seeder
{
    /**
     * Seed Anka Integrated Farms Limited locations and pens.
     */
    public function run(): void
    {
        $gusau = Farm::query()->updateOrCreate(
            ['code' => 'GUS'],
            [
                'name' => 'Gusau Farm',
                'location' => 'Gusau, Zamfara State',
                'address' => 'Gusau Poultry Operations Site, Zamfara State',
                'latitude' => 12.1704000,
                'longitude' => 6.6642000,
                'status' => FarmStatus::Active,
                'established_year' => 2016,
                'notes' => 'Primary commercial layer farm established 2015–2017.',
            ],
        );

        $anka = Farm::query()->updateOrCreate(
            ['code' => 'ANK'],
            [
                'name' => 'Anka Farm',
                'location' => 'Anka, Zamfara State',
                'address' => 'Anka Poultry Operations Site, Zamfara State',
                'latitude' => 12.1135000,
                'longitude' => 5.9268000,
                'status' => FarmStatus::Active,
                'established_year' => 2024,
                'notes' => 'Expansion farm established in 2024 with one operational pen and a second pen under development.',
            ],
        );

        $pens = [
            [
                'farm_id' => $gusau->id,
                'code' => 'PEN-1',
                'name' => 'Gusau Layer Pen 1',
                'type' => PenType::Layer,
                'capacity' => 2800,
                'status' => PenStatus::Active,
            ],
            [
                'farm_id' => $gusau->id,
                'code' => 'PEN-2',
                'name' => 'Gusau Layer Pen 2',
                'type' => PenType::Layer,
                'capacity' => 2800,
                'status' => PenStatus::Active,
            ],
            [
                'farm_id' => $anka->id,
                'code' => 'PEN-1',
                'name' => 'Anka Layer Pen 1',
                'type' => PenType::Layer,
                'capacity' => 2800,
                'status' => PenStatus::Active,
            ],
            [
                'farm_id' => $anka->id,
                'code' => 'PEN-2',
                'name' => 'Anka Layer Pen 2',
                'type' => PenType::Layer,
                'capacity' => 2800,
                'status' => PenStatus::UnderDevelopment,
            ],
        ];

        foreach ($pens as $pen) {
            Pen::query()->updateOrCreate(
                ['farm_id' => $pen['farm_id'], 'code' => $pen['code']],
                $pen,
            );
        }
    }
}

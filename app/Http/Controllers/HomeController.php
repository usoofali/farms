<?php

namespace App\Http\Controllers;

use App\Enums\FarmStatus;
use App\Models\EggGrade;
use App\Models\Farm;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Render the public landing page for Anka Integrated Farms Limited.
     */
    public function __invoke(): Response
    {
        $farms = Farm::query()
            ->where('status', FarmStatus::Active->value)
            ->orderBy('established_year')
            ->orderBy('name')
            ->get(['id', 'name', 'location', 'address', 'phone', 'established_year'])
            ->map(static fn (Farm $farm): array => [
                'id' => $farm->id,
                'name' => $farm->name,
                'location' => $farm->location,
                'address' => $farm->address,
                'phone' => $farm->phone,
                'established_year' => $farm->established_year,
            ])
            ->values();

        $eggGrades = EggGrade::query()
            ->where('is_active', true)
            ->where('is_saleable', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'eggs_per_crate'])
            ->map(static fn (EggGrade $grade): array => [
                'id' => $grade->id,
                'name' => $grade->name,
                'eggs_per_crate' => $grade->eggs_per_crate,
            ])
            ->values();

        return Inertia::render('Welcome', [
            'farms' => $farms,
            'eggGrades' => $eggGrades,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\FarmStatus;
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

        return Inertia::render('Welcome', [
            'farms' => $farms,
        ]);
    }
}

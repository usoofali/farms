<?php

namespace App\Http\Controllers;

use App\Enums\FarmStatus;
use App\Http\Requests\FarmStoreRequest;
use App\Http\Requests\FarmUpdateRequest;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FarmController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $farms = Farm::query()
            ->accessibleTo($user)
            ->withCount('pens')
            ->withSum('pens', 'capacity')
            ->withSum('pens', 'current_population')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Farm $farm): array => [
                'id' => $farm->id,
                'code' => $farm->code,
                'name' => $farm->name,
                'location' => $farm->location,
                'phone' => $farm->phone,
                'status' => $farm->status->value,
                'established_year' => $farm->established_year,
                'pens_count' => (int) ($farm->pens_count ?? 0),
                'total_capacity' => (int) ($farm->pens_sum_capacity ?? 0),
                'current_population' => (int) ($farm->pens_sum_current_population ?? 0),
            ]);

        return Inertia::render('farms/Index', [
            'farms' => $farms,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'per_page' => $perPage,
            ],
            'statuses' => array_map(
                static fn (FarmStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                FarmStatus::cases(),
            ),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('farms/Create', [
            'statuses' => array_map(
                static fn (FarmStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                FarmStatus::cases(),
            ),
        ]);
    }

    public function store(FarmStoreRequest $request): RedirectResponse
    {
        $farm = Farm::query()->create([
            ...$request->validated(),
            'code' => strtoupper($request->string('code')->toString()),
        ]);

        return redirect()
            ->route('farms.show', $farm)
            ->with('success', "Farm \"{$farm->name}\" created successfully.");
    }

    public function show(Request $request, Farm $farm): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($farm->id), 403);

        $pens = $farm->pens()
            ->orderBy('code')
            ->paginate(10)
            ->withQueryString()
            ->through(static fn ($pen): array => [
                'id' => $pen->id,
                'code' => $pen->code,
                'name' => $pen->name,
                'type' => $pen->type->value,
                'capacity' => $pen->capacity,
                'current_population' => $pen->current_population,
                'status' => $pen->status->value,
            ]);

        return Inertia::render('farms/Show', [
            'farm' => [
                'id' => $farm->id,
                'code' => $farm->code,
                'name' => $farm->name,
                'location' => $farm->location,
                'address' => $farm->address,
                'latitude' => $farm->latitude,
                'longitude' => $farm->longitude,
                'phone' => $farm->phone,
                'status' => $farm->status->value,
                'established_year' => $farm->established_year,
                'notes' => $farm->notes,
                'total_capacity' => (int) $farm->pens()->sum('capacity'),
                'current_population' => (int) $farm->pens()->sum('current_population'),
            ],
            'pens' => $pens,
        ]);
    }

    public function edit(Request $request, Farm $farm): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($farm->id), 403);

        return Inertia::render('farms/Edit', [
            'farm' => $farm,
            'statuses' => array_map(
                static fn (FarmStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                FarmStatus::cases(),
            ),
        ]);
    }

    public function update(FarmUpdateRequest $request, Farm $farm): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($farm->id), 403);

        $farm->update([
            ...$request->validated(),
            'code' => strtoupper($request->string('code')->toString()),
        ]);

        return redirect()
            ->route('farms.show', $farm)
            ->with('success', "Farm \"{$farm->name}\" updated successfully.");
    }

    public function destroy(Request $request, Farm $farm): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($farm->id), 403);

        $liveBirds = (int) $farm->pens()->sum('current_population');
        if ($liveBirds > 0) {
            return back()->with('error', 'Cannot delete a farm that still holds live birds.');
        }

        $name = $farm->name;
        $farm->delete();

        return redirect()
            ->route('farms.index')
            ->with('success', "Farm \"{$name}\" deleted.");
    }
}

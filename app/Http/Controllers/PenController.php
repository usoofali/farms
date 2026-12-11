<?php

namespace App\Http\Controllers;

use App\Enums\PenStatus;
use App\Enums\PenType;
use App\Http\Requests\PenStoreRequest;
use App\Http\Requests\PenUpdateRequest;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PenController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $search = $request->string('search')->trim()->toString();
        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);
        $status = $request->string('status')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $pens = Pen::query()
            ->with('farm:id,code,name')
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->orderBy('farm_id')
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Pen $pen): array => [
                'id' => $pen->id,
                'farm_id' => $pen->farm_id,
                'farm_name' => $pen->farm?->name,
                'farm_code' => $pen->farm?->code,
                'code' => $pen->code,
                'name' => $pen->name,
                'type' => $pen->type->value,
                'type_label' => $pen->type->label(),
                'capacity' => $pen->capacity,
                'current_population' => $pen->current_population,
                'available_capacity' => $pen->availableCapacity(),
                'occupancy_pct' => $pen->occupancyPercent(),
                'status' => $pen->status->value,
            ]);

        return Inertia::render('pens/Index', [
            'pens' => $pens,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'farm_id' => $farmId,
                'status' => $status,
                'per_page' => $perPage,
            ],
            'statuses' => array_map(
                static fn (PenStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                PenStatus::cases(),
            ),
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('pens/Create', [
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'types' => array_map(
                static fn (PenType $t): array => ['value' => $t->value, 'label' => $t->label()],
                PenType::cases(),
            ),
            'statuses' => array_map(
                static fn (PenStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                PenStatus::cases(),
            ),
            'defaultFarmId' => $request->integer('farm_id') ?: ($request->hasSession() ? $request->session()->get('active_farm_id') : null),
        ]);
    }

    public function store(PenStoreRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($request->integer('farm_id')), 403);

        $pen = Pen::query()->create([
            ...$request->validated(),
            'code' => strtoupper($request->string('code')->toString()),
            'current_population' => 0,
        ]);

        return redirect()
            ->route('pens.index')
            ->with('success', "Pen \"{$pen->name}\" created successfully.");
    }

    public function edit(Request $request, Pen $pen): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($pen->farm_id), 403);

        return Inertia::render('pens/Edit', [
            'pen' => $pen,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'types' => array_map(
                static fn (PenType $t): array => ['value' => $t->value, 'label' => $t->label()],
                PenType::cases(),
            ),
            'statuses' => array_map(
                static fn (PenStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                PenStatus::cases(),
            ),
        ]);
    }

    public function update(PenUpdateRequest $request, Pen $pen): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($pen->farm_id), 403);
        abort_unless($user->canAccessFarm($request->integer('farm_id')), 403);

        if ($request->integer('capacity') < $pen->current_population) {
            return back()->withErrors([
                'capacity' => "Capacity cannot be less than current live bird population ({$pen->current_population}).",
            ]);
        }

        $pen->update([
            ...$request->validated(),
            'code' => strtoupper($request->string('code')->toString()),
        ]);

        return redirect()
            ->route('pens.index')
            ->with('success', "Pen \"{$pen->name}\" updated successfully.");
    }

    public function destroy(Request $request, Pen $pen): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($pen->farm_id), 403);

        if ($pen->current_population > 0) {
            return back()->with('error', 'Cannot delete a pen that currently holds live birds.');
        }

        $name = $pen->name;
        $pen->delete();

        return redirect()
            ->route('pens.index')
            ->with('success', "Pen \"{$name}\" deleted.");
    }
}

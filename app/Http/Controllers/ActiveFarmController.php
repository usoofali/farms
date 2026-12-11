<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActiveFarmController extends Controller
{
    /**
     * Switch the active farm scope in the user's session.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'farm_id' => ['nullable', 'integer', 'exists:farms,id'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $farmId = isset($validated['farm_id']) ? (int) $validated['farm_id'] : null;

        if ($farmId === null) {
            abort_unless($user->hasAllFarmsAccess(), 403);
            $request->session()->forget('active_farm_id');

            return back()->with('success', 'Switched to All Farms view.');
        }

        abort_unless($user->canAccessFarm($farmId), 403);
        $request->session()->put('active_farm_id', $farmId);

        return back()->with('success', 'Active farm updated.');
    }
}

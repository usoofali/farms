<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetActiveFarm
{
    /**
     * Ensure the session's active_farm_id stays valid for the authenticated user.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $activeFarmId = $request->session()->get('active_farm_id');

        if ($activeFarmId !== null && ! $user->canAccessFarm((int) $activeFarmId)) {
            $request->session()->forget('active_farm_id');
            $activeFarmId = null;
        }

        if ($activeFarmId === null && ! $user->hasAllFarmsAccess()) {
            $primaryFarm = $user->farms()
                ->orderByDesc('farm_user.is_primary')
                ->orderBy('farms.name')
                ->first();

            if ($primaryFarm !== null) {
                $request->session()->put('active_farm_id', $primaryFarm->id);
            }
        }

        return $next($request);
    }
}

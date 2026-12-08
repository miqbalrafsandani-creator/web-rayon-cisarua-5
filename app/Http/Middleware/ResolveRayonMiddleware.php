<?php

namespace App\Http\Middleware;

use App\Support\CurrentRayon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveRayonMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $currentRayon = app(CurrentRayon::class);

        $currentRayon->set(null);

        $user = $request->user();

        if ($user === null || $request->routeIs(['password.edit', 'password.update'])) {
            return $next($request);
        }

        if (! $user->hasKnownRole()) {
            abort(403, 'Role akun Anda tidak dikenali. Hubungi Super Admin.');
        }

        $selectedRayonId = $request->session()->get('active_rayon_id');
        $rayon = $currentRayon->resolveFor($user, $selectedRayonId);

        if ($rayon === null) {
            abort(403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi Super Admin.');
        }

        if ($user->isGlobalOperator() && (int) $selectedRayonId !== $rayon->id) {
            $request->session()->put('active_rayon_id', $rayon->id);
        }

        $currentRayon->set($rayon);
        $request->attributes->set('currentRayon', $rayon);

        return $next($request);
    }
}

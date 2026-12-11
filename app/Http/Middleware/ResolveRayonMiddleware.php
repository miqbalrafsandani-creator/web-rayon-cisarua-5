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
            abort(403, 'Role akun Anda tidak dikenali. Hubungi pengelola teknis.');
        }

        $rayon = $currentRayon->resolveFor($user);

        if ($rayon === null) {
            abort(403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi pengelola teknis.');
        }

        $currentRayon->set($rayon);
        $request->attributes->set('currentRayon', $rayon);

        return $next($request);
    }
}

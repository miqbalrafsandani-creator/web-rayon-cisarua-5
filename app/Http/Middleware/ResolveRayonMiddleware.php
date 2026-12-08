<?php

namespace App\Http\Middleware;

use App\Support\CurrentRayon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveRayonMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $currentRayon = app(CurrentRayon::class);

        // Bersihkan konteks dari request sebelumnya sebagai pengaman
        // tambahan pada runtime proses panjang; instance scoped juga
        // dibersihkan container di batas antar-request.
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

        // Perbarui session bila pilihan semula kosong atau hasil fallback
        // berbeda dari pilihan, agar konteks tidak valid tidak terus dipakai.
        if ($user->isGlobalOperator() && (int) $selectedRayonId !== $rayon->id) {
            $request->session()->put('active_rayon_id', $rayon->id);
        }

        $currentRayon->set($rayon);
        $request->attributes->set('currentRayon', $rayon);

        return $next($request);
    }
}

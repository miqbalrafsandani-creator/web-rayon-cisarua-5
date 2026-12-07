<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Support\CurrentRayon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RayonSwitchController extends Controller
{
    /**
     * Simpan rayon aktif terpilih ke session Super Admin.
     *
     * Endpoint ini sengaja tidak melewati ResolveRayonMiddleware agar
     * Super Admin tetap dapat mengganti pilihan walaupun pilihan session
     * sebelumnya sudah tidak valid.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rayon_id' => [
                'required',
                'integer',
                Rule::exists('rayons', 'id')->where('is_active', true),
            ],
        ]);

        $rayon = Rayon::query()->whereKey($data['rayon_id'])->firstOrFail();

        $request->session()->put('active_rayon_id', $rayon->id);
        app(CurrentRayon::class)->set($rayon);

        return back()->with('success', 'Rayon aktif berhasil diubah ke '.$rayon->name.'.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\RayonGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RayonController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Rayon::class), 403);

        $groups = RayonGroup::query()
            ->whereHas('rayons')
            ->with(['rayons' => function ($query) {
                $query->withCount(['students', 'users'])
                    ->orderByRaw('LENGTH(name) ASC, name ASC');
            }])
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->get();

        $ungroupedRayons = Rayon::query()
            ->whereNull('rayon_group_id')
            ->withCount(['students', 'users'])
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->get();

        $rayonGroupOptions = RayonGroup::query()
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->get(['id', 'name']);

        return view('rayons.index', compact('groups', 'ungroupedRayons', 'rayonGroupOptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('create', Rayon::class), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255', Rule::unique('rayons', 'code'), 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string', 'max:255'],
            'rayon_group_id' => ['nullable', 'integer', Rule::exists('rayon_groups', 'id')],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        Rayon::create($data);

        return to_route('rayons.index')->with('success', 'Rayon berhasil ditambahkan.');
    }

    public function update(Request $request, Rayon $rayon): RedirectResponse
    {
        abort_unless($request->user()->can('update', $rayon), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'rayon_group_id' => ['nullable', 'integer', Rule::exists('rayon_groups', 'id')],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        $rayon->update($data);

        return to_route('rayons.index')->with('success', 'Rayon berhasil diperbarui.');
    }

    public function destroy(Request $request, Rayon $rayon): RedirectResponse
    {
        abort_unless($request->user()->can('delete', $rayon), 404);

        DB::transaction(function () use ($rayon) {
            $lockedRayon = Rayon::query()->whereKey($rayon->id)->lockForUpdate()->firstOrFail();

            $hasRelatedData = $lockedRayon->students()->exists()
                || $lockedRayon->users()->exists()
                || $lockedRayon->schedules()->exists()
                || $lockedRayon->events()->exists()
                || $lockedRayon->dutySchedules()->exists();

            if ($hasRelatedData) {
                throw ValidationException::withMessages([
                    'rayon' => 'Rayon masih memiliki data terkait dan tidak dapat dihapus. Nonaktifkan rayon ini sebagai gantinya.',
                ]);
            }

            $lockedRayon->delete();
        });

        return to_route('rayons.index')->with('success', 'Rayon berhasil dihapus.');
    }
}

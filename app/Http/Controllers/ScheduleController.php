<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\Schedule;
use App\Support\CurrentRayon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $schedules = Schedule::query()
            ->forRayon($this->currentRayon()->id)
            ->with('uploader')
            ->withCount('downloads')
            ->when($request->filled('rombel'), fn ($query) => $query->where('rombel', 'like', '%'.$request->string('rombel')->toString().'%'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('schedules.index', compact('schedules'));
    }

    public function create(): View
    {
        return view('schedules.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rombel' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xlsx,xls,csv,ods', 'max:10240'],
        ]);

        $file = $request->file('file');
        $data['file_path'] = $file->store('schedules', 'local');
        $data['file_name'] = $file->getClientOriginalName();
        $data['uploaded_by'] = $request->user()->id;
        $data['rayon_id'] = $this->currentRayon()->id;

        unset($data['file']);

        Schedule::create($data);

        return to_route('schedules.index')->with('success', 'Jadwal berhasil ditambahkan.');
    }

    public function edit(Schedule $schedule): View
    {
        abort_unless(auth()->user()->can('update', $schedule), 404);

        return view('schedules.edit', compact('schedule'));
    }

    public function update(Request $request, Schedule $schedule): RedirectResponse
    {
        abort_unless($request->user()->can('update', $schedule), 404);

        $data = $request->validate([
            'rombel' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,xlsx,xls,csv,ods', 'max:10240'],
        ]);

        if ($request->hasFile('file')) {
            if ($schedule->file_path) {
                Storage::disk('local')->delete($schedule->file_path);
            }

            $file = $request->file('file');
            $data['file_path'] = $file->store('schedules', 'local');
            $data['file_name'] = $file->getClientOriginalName();
        }

        unset($data['file']);

        $schedule->update($data);

        return to_route('schedules.index')->with('success', 'Jadwal berhasil diperbarui.');
    }

    public function download(Request $request, Schedule $schedule): StreamedResponse
    {
        abort_unless($request->user()->can('view', $schedule), 404);

        abort_unless($schedule->file_path && Storage::disk('local')->exists($schedule->file_path), 404);

        $schedule->downloads()->firstOrCreate(['user_id' => $request->user()->id]);

        return Storage::disk('local')->download($schedule->file_path, $schedule->file_name);
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        abort_unless(auth()->user()->can('delete', $schedule), 404);

        if ($schedule->file_path) {
            Storage::disk('local')->delete($schedule->file_path);
        }

        $schedule->downloads()->delete();
        $schedule->delete();

        return to_route('schedules.index')->with('success', 'Jadwal berhasil dihapus.');
    }

    /**
     * Rayon konteks dari server (bukan dari input), seperti DashboardController.
     */
    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi Super Admin.');

        return $rayon;
    }
}

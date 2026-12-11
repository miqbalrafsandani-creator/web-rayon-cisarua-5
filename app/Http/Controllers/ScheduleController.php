<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\Schedule;
use App\Support\CurrentRayon;
use App\Support\XlsxReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
            ->when($request->filled('rombel'), fn ($query) => $query->where('rombel', 'like', '%'.$request->string('rombel')->toString().'%'))
            ->when($request->filled('search'), fn ($query) => $query->where('title', 'like', '%'.$request->string('search')->toString().'%'))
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
            'title' => ['nullable', 'string', 'max:255'],
            'rombel' => ['nullable', 'string', 'max:50'],
            'file' => ['nullable', 'required_without:files', 'file', $this->scheduleFileRule(), 'max:10240'],
            'files' => ['nullable', 'required_without:file', 'array'],
            'files.*' => ['file', $this->scheduleFileRule(), 'max:10240'],
        ]);

        $files = $request->hasFile('files') ? $request->file('files') : [$request->file('file')];
        $rayonId = $this->currentRayon()->id;
        $title = trim((string) ($data['title'] ?? ''));

        $storedPaths = [];

        try {
            DB::transaction(function () use ($files, $rayonId, $request, $title, &$storedPaths) {
                foreach ($files as $file) {
                    $fileTitle = $title !== '' && count($files) === 1
                        ? $title
                        : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

                    $storedPath = $file->store('schedules', 'local');
                    $storedPaths[] = $storedPath;

                    Schedule::create([
                        'rayon_id' => $rayonId,
                        'rombel' => null,
                        'title' => $fileTitle !== '' ? $fileTitle : 'Jadwal Pelajaran',
                        'file_path' => $storedPath,
                        'file_name' => $file->getClientOriginalName(),
                        'uploaded_by' => $request->user()->id,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            // The DB transaction rolled back; remove files already stored
            // so a failed multi-upload leaves no orphans behind.
            foreach ($storedPaths as $storedPath) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        return to_route('schedules.index')->with('success', count($files) > 1 ? count($files).' file jadwal berhasil ditambahkan.' : 'Jadwal berhasil ditambahkan.');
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
            'title' => ['nullable', 'string', 'max:255'],
            'rombel' => ['nullable', 'string', 'max:50'],
            'file' => ['nullable', 'file', $this->scheduleFileRule(), 'max:10240'],
        ]);

        $data['title'] = trim((string) ($data['title'] ?? '')) !== '' ? $data['title'] : $schedule->title;
        $data['rombel'] = null;

        unset($data['file']);

        $previousPath = $schedule->file_path;
        $newPath = null;

        try {
            if ($request->hasFile('file')) {
                $file = $request->file('file');
                $newPath = $file->store('schedules', 'local');
                $data['file_path'] = $newPath;
                $data['file_name'] = $file->getClientOriginalName();
            }

            DB::transaction(function () use ($schedule, $data) {
                $schedule->update($data);
            });
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }

            throw $exception;
        }

        // Only remove the previous file once the replacement is stored
        // and the database record points at it.
        if ($newPath !== null && $previousPath && $previousPath !== $newPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return to_route('schedules.index')->with('success', 'Jadwal berhasil diperbarui.');
    }

    public function preview(Request $request, Schedule $schedule): View
    {
        abort_unless($request->user()->can('view', $schedule), 404);

        abort_unless($schedule->file_path && Storage::disk('local')->exists($schedule->file_path), 404);

        $extension = strtolower(pathinfo((string) $schedule->file_name, PATHINFO_EXTENSION));

        if ($extension === 'pdf') {
            return view('schedules.preview', [
                'schedule' => $schedule,
                'mode' => 'pdf',
                'rows' => [],
                'previewError' => null,
            ]);
        }

        if ($extension === 'xlsx') {
            try {
                $rows = XlsxReader::read(Storage::disk('local')->path($schedule->file_path));
                $previewError = null;
            } catch (\Throwable) {
                $rows = [];
                $previewError = 'Isi file Excel tidak dapat dibaca. Silakan unduh file aslinya untuk melihat jadwal.';
            }

            return view('schedules.preview', [
                'schedule' => $schedule,
                'mode' => 'xlsx',
                'rows' => $rows,
                'previewError' => $previewError,
            ]);
        }

        return view('schedules.preview', [
            'schedule' => $schedule,
            'mode' => 'unsupported',
            'rows' => [],
            'previewError' => 'Pratinjau hanya tersedia untuk file Excel (.xlsx) dan PDF. Silakan unduh file aslinya.',
        ]);
    }

    public function stream(Request $request, Schedule $schedule): StreamedResponse
    {
        abort_unless($request->user()->can('view', $schedule), 404);

        abort_unless($schedule->file_path && Storage::disk('local')->exists($schedule->file_path), 404);

        $extension = strtolower(pathinfo((string) $schedule->file_name, PATHINFO_EXTENSION));

        abort_unless($extension === 'pdf', 404);

        return Storage::disk('local')->response($schedule->file_path, $schedule->file_name, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', (string) $schedule->file_name).'"',
        ]);
    }

    public function download(Request $request, Schedule $schedule): StreamedResponse
    {
        abort_unless($request->user()->can('view', $schedule), 404);

        abort_unless($schedule->file_path && Storage::disk('local')->exists($schedule->file_path), 404);

        return Storage::disk('local')->download($schedule->file_path, $schedule->file_name);
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        abort_unless(auth()->user()->can('delete', $schedule), 404);

        if ($schedule->file_path) {
            Storage::disk('local')->delete($schedule->file_path);
        }

        $schedule->delete();

        return to_route('schedules.index')->with('success', 'Jadwal berhasil dihapus.');
    }

    private function scheduleFileRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                $fail('File jadwal tidak valid.');

                return;
            }

            $extension = strtolower($value->getClientOriginalExtension());
            $mime = $value->getMimeType();

            $isPdf = $extension === 'pdf' && in_array($mime, ['application/pdf', 'application/x-pdf'], true);

            // MIME/extension alone are spoofable, and real .xlsx files are
            // often sniffed as application/zip; verify the ZIP really
            // contains a workbook before accepting it.
            $isXlsx = $extension === 'xlsx'
                && in_array($mime, [
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/zip',
                    'application/octet-stream',
                ], true)
                && XlsxReader::isValidWorkbook($value->getPathname());

            if (! $isPdf && ! $isXlsx) {
                $fail('File jadwal harus berupa Excel (.xlsx) atau PDF (.pdf) yang valid.');
            }
        };
    }

    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi pengelola teknis.');

        return $rayon;
    }
}

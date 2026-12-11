@extends('layouts.app')

@section('content')
<div>
    <p class="eyebrow">Jadwal</p>
    <h1 class="page-title mt-1">Jadwal Pelajaran</h1>
    <p class="page-subtitle">File jadwal pelajaran yang dapat dilihat dan diunduh siswa.</p>
</div>

@if (auth()->user()->isAdmin())
    <form method="POST" action="{{ route('schedules.store') }}" enctype="multipart/form-data" class="mt-6 rounded-xl border border-dashed border-brand-600/40 bg-brand-50/40 p-5 sm:p-6">
        @csrf
        <p class="text-sm font-semibold text-ink">Unggah file jadwal hasil unduhan Google Sheets</p>
        <p class="mt-1 text-xs text-muted">Excel (.xlsx) atau PDF (.pdf), maks 10 MB per file. Satu file dapat berisi jadwal seluruh rombel, dan beberapa file dapat dipilih sekaligus.</p>
        <div class="mt-4 text-left">
            <input name="title" placeholder="Judul (opsional bila banyak file; bila kosong memakai nama file)" class="field">
        </div>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
            <input id="scheduleQuickFile" data-upload-input type="file" name="files[]" accept=".xlsx,.pdf" multiple required class="field-file w-full sm:flex-1">
            <button type="button" class="btn btn-secondary shrink-0" data-cancel-upload-form>Batal</button>
            <button class="btn btn-primary shrink-0">
                <i data-lucide="upload" class="h-4 w-4"></i>
                Simpan Jadwal
            </button>
        </div>
    </form>
@endif

<form method="GET" action="{{ route('schedules.index') }}" class="mt-6 flex flex-wrap gap-3">
    <div class="relative w-full max-w-xs">
        <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
        <input name="search" value="{{ request('search') }}" placeholder="Cari judul jadwal..." class="field pl-10">
    </div>
    <button type="submit" class="btn btn-ink">Cari</button>
</form>

<div class="panel mt-5">
    <div class="border-b border-line px-5 py-4 sm:px-6">
        <h2 class="card-title">File Jadwal</h2>
    </div>
    <div class="p-5 sm:p-6 sm:pt-2">
        <div class="divide-y divide-line/70">
            @forelse ($schedules as $schedule)
                @php
                    $ext = $schedule->file_name ? strtoupper(pathinfo($schedule->file_name, PATHINFO_EXTENSION)) : 'FILE';
                    $extColors = [
                        'XLSX' => 'bg-emerald-700',
                        'XLS' => 'bg-emerald-700',
                        'CSV' => 'bg-emerald-700',
                        'PDF' => 'bg-red-600',
                        'DOC' => 'bg-sky-600',
                        'DOCX' => 'bg-sky-600',
                        'ODS' => 'bg-teal-600',
                    ];
                @endphp
                <div class="flex flex-col justify-between gap-4 py-4 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 items-center gap-4">
                        <span class="file-badge {{ $extColors[$ext] ?? 'bg-brand-800' }}">
                            {{ $ext ?: 'FILE' }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink">{{ $schedule->title }}</p>
                            <p class="mt-0.5 truncate text-xs text-muted">
                                @if ($schedule->rombel) Kelas {{ $schedule->rombel }} &bull; @endif{{ $schedule->file_name }} &bull; oleh {{ $schedule->uploader?->name ?? 'Admin' }}
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-4 text-sm font-medium">
                        @if ($schedule->file_path)
                            <a class="link-primary inline-flex items-center gap-1.5" href="{{ route('schedules.preview', $schedule) }}">
                                <i data-lucide="eye" class="h-4 w-4"></i>
                                Lihat
                            </a>
                            <a class="link-primary inline-flex items-center gap-1.5" href="{{ route('schedules.download', $schedule) }}">
                                <i data-lucide="download" class="h-4 w-4"></i>
                                Unduh
                            </a>
                        @endif
                        @if (auth()->user()->isAdmin())
                            <a class="link-action" href="{{ route('schedules.edit', $schedule) }}">Edit</a>
                            <form class="inline" method="POST" action="{{ route('schedules.destroy', $schedule) }}" onsubmit="return confirm('Hapus jadwal ini?')">
                                @csrf
                                @method('DELETE')
                                <button class="link-danger">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-muted"><i data-lucide="calendar" class="mx-auto mb-2 block h-6 w-6 text-amber-600"></i>Belum ada jadwal pelajaran.</p>
            @endforelse
        </div>
        @if ($schedules->hasPages())
            <div class="pagination-wrap mt-2 border-t border-line pt-4">{{ $schedules->links() }}</div>
        @endif
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
@php
    $majorBadges = [
        'PPLG' => 'badge-sky',
        'DKV' => 'badge-rose',
        'TJKT' => 'badge-cyan',
        'HTL' => 'badge-amber',
        'PMN' => 'badge-emerald',
        'KLN' => 'badge-orange',
        'MPLB' => 'badge-violet',
    ];
    $executionBadges = [
        'Sudah Piket' => 'badge-emerald',
        'Belum Piket' => 'badge-amber',
        'Izin' => 'badge-sky',
    ];
    $historyRoute = $type === 'toilet' ? 'duties.toilet.history' : 'duties.rayon.history';
    $backRoute = $type === 'toilet' ? 'duties.toilet' : 'duties.rayon';
    $exportRoute = $type === 'toilet' ? 'duties.toilet.historyExport' : 'duties.rayon.historyExport';
@endphp
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Piket</p>
        <h1 class="page-title mt-1">Riwayat Piket {{ ucfirst($type) }}</h1>
        <p class="page-subtitle">Lihat kembali pelaksanaan piket pada tanggal-tanggal sebelumnya.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if (auth()->user()->isAdmin())
            <a href="{{ route($exportRoute, request()->only(['day', 'search', 'date'])) }}" class="btn btn-secondary">
                <i data-lucide="download" class="h-4 w-4"></i>
                Export CSV
            </a>
            <button type="button" onclick="window.print()" class="btn btn-secondary">
                <i data-lucide="printer" class="h-4 w-4"></i>
                Cetak
            </button>
        @endif
        <a href="{{ route($backRoute) }}" class="btn btn-secondary">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali
        </a>
    </div>
</div>

<div class="panel panel-pad mt-6">
    <h3 class="card-title">Rekap Pelaksanaan Piket</h3>
    <p class="card-subtitle mt-0.5">Ringkasan minggu {{ $recapWeekStart->translatedFormat('d M Y') }} - {{ $recapWeekEnd->translatedFormat('d M Y') }}</p>
    <div class="mt-4 grid grid-cols-3 gap-3">
        <div class="rounded-xl border border-line border-t-4 border-t-emerald-500 bg-paper p-4">
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Sudah Piket</p>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $recap['Sudah Piket'] ?? 0 }}</p>
        </div>
        <div class="rounded-xl border border-line border-t-4 border-t-amber-500 bg-paper p-4">
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Belum Piket</p>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $recap['Belum Piket'] ?? 0 }}</p>
        </div>
        <div class="rounded-xl border border-line border-t-4 border-t-sky-500 bg-paper p-4">
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Izin</p>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $recap['Izin'] ?? 0 }}</p>
        </div>
    </div>
</div>


<div class="panel mt-5 overflow-hidden">
    <div class="border-b border-line px-5 py-4 sm:px-6">
        <h3 class="card-title">Data Riwayat Piket</h3>
        <p class="card-subtitle mt-0.5">Pelaksanaan piket {{ ucfirst($type) }} berdasarkan hari yang dipilih.</p>
    </div>

    <form method="GET" action="{{ route($historyRoute) }}" data-live-filter class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4 sm:px-6">
        <select name="day" class="field w-auto">
            <option value="" @selected($selectedDay === '')>Pilih Hari</option>
            @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $dayOption)
                <option value="{{ $dayOption }}" @selected($selectedDay === $dayOption)>{{ $dayOption }}</option>
            @endforeach
        </select>
        <div class="relative w-full sm:w-72">
            <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
            <input name="search" value="{{ request('search') }}" placeholder="Cari nama siswa atau NIS..." class="field pl-10" data-student-autocomplete data-endpoint="{{ route('students.search') }}">
        </div>
    </form>

    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Tanggal Pelaksanaan</th>
                    <th>Nama Siswa</th>
                    <th>NIS</th>
                    <th>Kelas</th>
                    <th>Jurusan</th>
                    <th>Rombel</th>
                    <th>Jenis Piket</th>
                    <th>Status Pelaksanaan</th>
                    <th>Keterangan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td class="whitespace-nowrap text-ink">{{ $row->execution_date->translatedFormat('d M Y') }}</td>
                        <td class="font-medium whitespace-nowrap text-ink">{{ $row->student?->full_name ?? $row->dutySchedule?->members ?? '-' }}</td>
                        <td class="text-ink">{{ $row->student?->nis ?? '-' }}</td>
                        <td class="text-ink">{{ $row->student?->class_level ?? '-' }}</td>
                        <td>
                            @if ($row->student)
                                <span class="badge {{ $majorBadges[$row->student->major] ?? 'badge-brand' }}">{{ $row->student->major }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-ink">{{ $row->student?->rombel ?? $row->dutySchedule?->rombel ?? '-' }}</td>
                        <td class="text-ink">
                            <span class="badge {{ $row->type === 'toilet' ? 'badge-cyan' : 'badge-brand' }}">{{ ucfirst($row->type) }}</span>
                        </td>
                        <td>
                            <span class="badge {{ $executionBadges[$row->status] ?? 'badge-neutral' }}">{{ $row->status }}</span>
                        </td>
                        <td class="text-ink-soft">{{ $row->notes ?: '-' }}</td>
                        <td>
                            @if (auth()->user()->isAdmin())
                                <div class="flex items-center gap-3">
                                    @if ($row->execution)
                                        @if ($row->execution->duty_schedule_id)
                                            <a class="link-primary" href="{{ route('duties.edit', $row->execution->duty_schedule_id) }}?execution_date={{ $row->execution_date->format('Y-m-d') }}">Edit</a>
                                        @endif
                                        <form method="POST" action="{{ route('duty-executions.destroy', $row->execution) }}" onsubmit="return confirm('Hapus data riwayat piket ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link-danger">Hapus</button>
                                        </form>
                                    @elseif ($row->dutySchedule)
                                        <a class="link-primary" href="{{ route('duties.edit', $row->dutySchedule->id) }}?execution_date={{ $row->execution_date->format('Y-m-d') }}">Input</a>
                                    @endif
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="empty-state"><i data-lucide="history" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada riwayat piket untuk filter ini.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $rows->links() }}</div>
    @endif
</div>
@endsection

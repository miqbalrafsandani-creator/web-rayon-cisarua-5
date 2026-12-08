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
@endphp
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Siswa</p>
        <h1 class="page-title mt-1">Teman Rayon</h1>
        <p class="page-subtitle">Daftar teman se-rayon {{ app(\App\Support\CurrentRayon::class)->get()?->name ?? 'rayon aktif' }}.</p>
    </div>
</div>

<form method="GET" action="{{ route('teman.index') }}" class="panel mt-6 grid grid-cols-1 gap-3 p-4 lg:grid-cols-6">
    <div class="relative min-w-0 lg:col-span-3">
        <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
        <input
            name="search"
            value="{{ request('search') }}"
            placeholder="Cari nama siswa atau NIS..."
            class="field pl-10"
        >
    </div>
    <select name="class_level" class="field min-w-0">
        <option value="">Kelas</option>
        @foreach (['X', 'XI', 'XII'] as $level)
            <option value="{{ $level }}" @selected(request('class_level') === $level)>Kelas {{ $level }}</option>
        @endforeach
    </select>
    <select name="major" class="field min-w-0">
        <option value="">Jurusan</option>
        @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
            <option value="{{ $major }}" @selected(request('major') === $major)>{{ $major }}</option>
        @endforeach
    </select>
    <div class="flex min-w-0 gap-2 lg:col-span-2">
        <select name="rombel" class="field">
            <option value="">Semua Rombel</option>
            @foreach ($rombels as $rombel)
                <option value="{{ $rombel }}" @selected(request('rombel') === $rombel)>{{ $rombel }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-ink shrink-0">Filter</button>
    </div>
</form>

<div class="panel mt-5 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="w-14">No</th>
                    <th>Nama Lengkap</th>
                    <th>Jurusan</th>
                    <th>Kelas</th>
                    <th>Rombel</th>
                    <th>Jadwal Piket</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($friends as $friend)
                    <tr>
                        <td class="text-muted">{{ $friends->firstItem() + $loop->index }}</td>
                        <td>
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold ring-1 ring-inset {{ $majorBadges[$friend->major] ?? 'badge-brand' }}">{{ strtoupper(substr($friend->full_name, 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <p class="font-semibold whitespace-nowrap text-ink">
                                        {{ $friend->full_name }}
                                        @if ($ownStudentId !== null && $ownStudentId === $friend->id)
                                            <span class="badge badge-brand ml-1">Anda</span>
                                        @endif
                                    </p>
                                    <p class="table-subtext">NIS: {{ $friend->nis }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge {{ $majorBadges[$friend->major] ?? 'badge-brand' }}">{{ $friend->major }}</span>
                        </td>
                        <td>
                            <span class="badge badge-neutral whitespace-nowrap">Kelas {{ $friend->class_level }}</span>
                        </td>
                        <td class="font-medium whitespace-nowrap text-ink">{{ $friend->rombel }}</td>
                        <td>
                            @forelse ($friend->dutySchedules as $dutySchedule)
                                <span class="badge badge-neutral whitespace-nowrap">
                                    {{ $dutySchedule->type === 'toilet' ? 'Piket Toilet' : 'Piket Rayon' }} &bull; {{ $dutySchedule->duty_date ? $dutySchedule->duty_date->translatedFormat('d M Y') : $dutySchedule->day }}
                                </span>
                            @empty
                                <span class="text-muted">-</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty-state"><i data-lucide="users" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada teman rayon yang cocok.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($friends->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $friends->links() }}</div>
    @endif
</div>

@endsection

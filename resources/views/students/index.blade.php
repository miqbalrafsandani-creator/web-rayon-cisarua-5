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
        <p class="eyebrow">Data Master</p>
        <h1 class="page-title mt-1">Data Siswa</h1>
        <p class="page-subtitle">{{ auth()->user()->canManageRayon() ? 'Kelola data siswa' : 'Daftar siswa' }} {{ app(\App\Support\CurrentRayon::class)->get()?->name ?? 'rayon aktif' }}.</p>
    </div>
    @can('create', \App\Models\Student::class)
        <a href="{{ route('students.create') }}" class="btn btn-primary">
            <i data-lucide="plus" class="h-4 w-4"></i>
            Tambah Siswa
        </a>
    @endif
</div>

<form method="GET" action="{{ route('students.index') }}" class="panel mt-6 grid gap-3 p-4 lg:grid-cols-6">
    <div class="relative lg:col-span-3">
        <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
        <input
            name="search"
            value="{{ request('search') }}"
            placeholder="Cari nama siswa atau NIS..."
            class="field pl-10"
            data-student-autocomplete
            data-endpoint="{{ route('students.search') }}"
        >
    </div>
    <select name="class_level" class="field">
        <option value="">Kelas</option>
        @foreach (['X', 'XI', 'XII'] as $level)
            <option value="{{ $level }}" @selected(request('class_level') === $level)>Kelas {{ $level }}</option>
        @endforeach
    </select>
    <select name="major" class="field">
        <option value="">Jurusan</option>
        @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
            <option value="{{ $major }}" @selected(request('major') === $major)>{{ $major }}</option>
        @endforeach
    </select>
    <div class="flex gap-2 lg:col-span-2">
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
                    <th>Akun</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    <tr>
                        <td class="text-muted">{{ $students->firstItem() + $loop->index }}</td>
                        <td>
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold ring-1 ring-inset {{ $majorBadges[$student->major] ?? 'badge-brand' }}">{{ strtoupper(substr($student->full_name, 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <a href="{{ route('students.show', $student) }}" class="font-semibold whitespace-nowrap text-ink transition hover:text-brand-700">{{ $student->full_name }}</a>
                                    <p class="table-subtext">NIS: {{ $student->nis }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge {{ $majorBadges[$student->major] ?? 'badge-brand' }}">{{ $student->major }}</span>
                        </td>
                        <td>
                            <span class="badge badge-neutral whitespace-nowrap">Kelas {{ $student->class_level }}</span>
                        </td>
                        <td class="font-medium whitespace-nowrap text-ink">{{ $student->rombel }}</td>
                        <td class="whitespace-nowrap">
                            @php $linkedAccount = $student->account ?? $student->user; @endphp
                            @if ($linkedAccount)
                                @if ($linkedAccount->isAccountActive())
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"></span>
                                        <span class="badge badge-emerald">Aktif</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-2 w-2 shrink-0 rounded-full bg-rose-500"></span>
                                        <span class="badge badge-rose">Tidak Aktif</span>
                                    </span>
                                @endif
                            @else
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-stone-300"></span>
                                    <span class="badge badge-neutral">Belum Memiliki Akun</span>
                                </span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <a class="btn btn-secondary btn-sm" href="{{ route('students.show', $student) }}">Detail</a>
                                @can('update', $student)
                                    <a class="btn btn-secondary btn-sm" href="{{ route('students.edit', $student) }}">Edit</a>
                                @endcan
                                @can('delete', $student)
                                    <form class="inline" method="POST" action="{{ route('students.destroy', $student) }}" onsubmit="return confirm('Hapus data siswa ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-danger-soft btn-sm">Hapus</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty-state"><i data-lucide="users" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Data siswa belum tersedia.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($students->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $students->links() }}</div>
    @endif
</div>

@endsection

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
    $attendanceBadges = [
        'Hadir' => 'badge-emerald',
        'Izin' => 'badge-sky',
        'Sakit' => 'badge-rose',
        'PKL' => 'badge-violet',
        'Dispensasi' => 'badge-amber',
        'Alfa' => 'bg-red-800 text-white',
        'Libur' => 'badge-neutral',
    ];
    $attendanceCardStyles = [
        'Hadir' => ['border' => 'border-t-emerald-500', 'icon' => 'user-check', 'dot' => 'bg-emerald-500'],
        'Izin' => ['border' => 'border-t-sky-500', 'icon' => 'mail', 'dot' => 'bg-sky-500'],
        'Sakit' => ['border' => 'border-t-rose-500', 'icon' => 'thermometer', 'dot' => 'bg-rose-500'],
        'PKL' => ['border' => 'border-t-violet-500', 'icon' => 'briefcase', 'dot' => 'bg-violet-500'],
        'Dispensasi' => ['border' => 'border-t-amber-500', 'icon' => 'clock', 'dot' => 'bg-amber-500'],
        'Alfa' => ['border' => 'border-t-red-800', 'icon' => 'user-x', 'dot' => 'bg-red-800'],
        'Libur' => ['border' => 'border-t-stone-400', 'icon' => 'sun', 'dot' => 'bg-stone-400'],
        'Belum Diisi' => ['border' => 'border-t-stone-400', 'icon' => 'clipboard-list', 'dot' => 'bg-stone-400'],
    ];
    $recapStats = [];
    foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa', 'Belum Diisi'] as $category) {
        $recapStats[] = ['label' => $category, 'value' => $attendanceRecap[$category] ?? 0, ...$attendanceCardStyles[$category]];
    }
    $weeklyRecapStats = [];
    foreach ($attendanceCategories as $category) {
        $weeklyRecapStats[] = ['label' => $category, 'value' => $attendanceWeekRecap[$category] ?? 0, ...$attendanceCardStyles[$category]];
    }
    $weeklyPresentTotal = $attendanceWeekRecap['Hadir'] ?? 0;
    $weeklyAbsentTotal = ($attendanceWeekRecap['Izin'] ?? 0) + ($attendanceWeekRecap['Sakit'] ?? 0) + ($attendanceWeekRecap['PKL'] ?? 0) + ($attendanceWeekRecap['Dispensasi'] ?? 0) + ($attendanceWeekRecap['Alfa'] ?? 0);
    $weeklyRecordedTotal = array_sum($attendanceWeekRecap);
@endphp

    <div>
        <p class="eyebrow">Monitoring Harian</p>
        <h1 class="page-title mt-1">Kehadiran Siswa</h1>
        <p class="page-subtitle">Pantau kehadiran dan aktivitas siswa berdasarkan tanggal.</p>
    </div>

    <div class="panel panel-pad mt-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h3 class="card-title">Rekap Kehadiran Siswa</h3>
                <p class="card-subtitle mt-0.5">Ringkasan untuk {{ $attendanceDate->translatedFormat('l, d F Y') }}</p>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
            @foreach ($recapStats as $stat)
                <div class="rounded-xl border border-line border-t-4 {{ $stat['border'] }} bg-paper p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">{{ $stat['label'] }}</p>
                        <i data-lucide="{{ $stat['icon'] }}" class="h-4 w-4 shrink-0 text-muted"></i>
                    </div>
                    <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $stat['value'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <div class="panel panel-pad mt-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="card-title">{{ auth()->user()->isAdmin() ? 'Rekap Kehadiran Minggu Ini' : 'Kehadiran Saya Minggu Ini' }}</h3>
                <p class="card-subtitle mt-0.5">Ringkasan statistik minggu berjalan.</p>
            </div>
            <p class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-line bg-paper px-3 py-1 text-xs whitespace-nowrap text-muted">
                <i data-lucide="calendar" class="h-3.5 w-3.5 shrink-0"></i>
                {{ $attendanceWeekStart->translatedFormat('d M Y') }} &ndash; {{ $attendanceWeekEnd->translatedFormat('d M Y') }}
            </p>
        </div>

        <div class="mt-5 grid gap-6 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl border border-line bg-paper p-4">
                        <p class="flex items-center gap-2 text-[13px] font-medium text-ink-soft">
                            <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500" aria-hidden="true"></span>
                            Total Hadir
                        </p>
                        <p class="mt-2 text-[28px] leading-none font-semibold tracking-tight text-ink tabular-nums">{{ $weeklyPresentTotal }}</p>
                    </div>
                    <div class="rounded-xl border border-line bg-paper p-4">
                        <p class="flex items-center gap-2 text-[13px] font-medium text-ink-soft">
                            <span class="h-2 w-2 shrink-0 rounded-full bg-stone-500" aria-hidden="true"></span>
                            Total Ketidakhadiran
                        </p>
                        <p class="mt-2 text-[28px] leading-none font-semibold tracking-tight text-ink tabular-nums">{{ $weeklyAbsentTotal }}</p>
                    </div>
                </div>
                <p class="mt-3 text-xs text-muted">Total tercatat minggu ini: {{ $weeklyRecordedTotal }}</p>
            </div>

            <ul class="grid content-start gap-x-8 sm:grid-cols-2 lg:col-span-3">
                @foreach ($weeklyRecapStats as $stat)
                    <li class="flex items-center gap-2.5 border-b border-line/70 py-2">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $stat['dot'] }}" aria-hidden="true"></span>
                        <span class="flex-1 text-sm text-ink-soft">{{ $stat['label'] }}</span>
                        <span class="text-sm font-semibold text-ink tabular-nums">{{ $stat['value'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="panel mt-5 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
            <div>
                <h3 class="card-title">Data Kehadiran Siswa</h3>
                <p class="card-subtitle mt-0.5">Riwayat Kehadiran Siswa untuk {{ $attendanceDate->translatedFormat('l, d F Y') }}</p>
            </div>
            @if (auth()->user()->isAdmin())
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('attendances.export', request()->only(['att_date', 'att_search', 'att_class_level', 'att_major', 'att_rombel', 'att_category'])) }}" class="btn btn-secondary">
                        <i data-lucide="download" class="h-4 w-4"></i>
                        Export CSV
                    </a>
                    <button type="button" onclick="window.print()" class="btn btn-secondary">
                        <i data-lucide="printer" class="h-4 w-4"></i>
                        Cetak
                    </button>
                    <a href="{{ route('attendances.bulkCreate') }}" class="btn btn-primary">
                        <i data-lucide="plus" class="h-4 w-4"></i>
                        Input Kehadiran
                    </a>
                </div>
            @endif
        </div>

        <form method="GET" action="{{ route('attendances.index') }}" data-live-filter class="grid gap-3 border-b border-line px-5 py-4 sm:grid-cols-2 sm:px-6 lg:grid-cols-6">
            <div class="relative lg:col-span-2">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
                <input name="att_search" value="{{ request('att_search') }}" placeholder="Cari nama siswa atau NIS..." class="field pl-10" data-student-autocomplete data-endpoint="{{ route('students.search') }}">
            </div>
            <input type="date" name="att_date" value="{{ request('att_date', $attendanceDate->format('Y-m-d')) }}" class="field">
            <select name="att_class_level" class="field">
                <option value="">Kelas</option>
                @foreach (['X', 'XI', 'XII'] as $level)
                    <option value="{{ $level }}" @selected(request('att_class_level') === $level)>Kelas {{ $level }}</option>
                @endforeach
            </select>
            <select name="att_major" class="field">
                <option value="">Jurusan</option>
                @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
                    <option value="{{ $major }}" @selected(request('att_major') === $major)>{{ $major }}</option>
                @endforeach
            </select>
            <select name="att_rombel" class="field">
                <option value="">Semua Rombel</option>
                @foreach ($rombels as $rombel)
                    <option value="{{ $rombel }}" @selected(request('att_rombel') === $rombel)>{{ $rombel }}</option>
                @endforeach
            </select>
            <select name="att_category" class="field">
                <option value="">Semua Kategori</option>
                @foreach ($attendanceCategories as $category)
                    <option value="{{ $category }}" @selected(request('att_category') === $category)>{{ $category }}</option>
                @endforeach
                <option value="belum" @selected(request('att_category') === 'belum')>Belum Diisi</option>
            </select>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-6">
                <button type="submit" class="btn btn-ink">Filter</button>
                <a href="{{ route('attendances.index', array_merge(request()->only(['att_search', 'att_class_level', 'att_major', 'att_rombel', 'att_category']), ['att_date' => now()->format('Y-m-d')])) }}" class="btn btn-secondary">Hari Ini</a>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="w-14">No</th>
                        <th>Nama Siswa</th>
                        <th>NIS</th>
                        <th>Kelas</th>
                        <th>Jurusan</th>
                        <th>Rombel</th>
                        <th>Tanggal</th>
                        <th>Kehadiran</th>
                        <th>Keterangan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($attendanceStudents as $student)
                        @php $record = $student->attendances->first(); @endphp
                        <tr>
                            <td class="text-muted">{{ $attendanceStudents->firstItem() + $loop->index }}</td>
                            <td class="font-medium text-ink">{{ $student->full_name }}</td>
                            <td class="text-ink">{{ $student->nis }}</td>
                            <td class="text-ink">{{ $student->class_level }}</td>
                            <td>
                                <span class="badge {{ $majorBadges[$student->major] ?? 'badge-brand' }}">{{ $student->major }}</span>
                            </td>
                            <td class="text-ink">{{ $student->rombel }}</td>
                            <td class="whitespace-nowrap text-ink">{{ $attendanceDate->translatedFormat('d M Y') }}</td>
                            <td>
                                @if ($record)
                                    <span class="badge {{ $attendanceBadges[$record->category] ?? 'badge-neutral' }}">{{ $record->category }}</span>
                                @else
                                    <span class="badge badge-neutral">Belum Diisi</span>
                                @endif
                            </td>
                            <td class="text-ink-soft">{{ $record?->notes ?: '-' }}</td>
                            <td class="whitespace-nowrap">
                                @if ($record)
                                    @if (auth()->user()->isAdmin())
                                        <a class="link-primary" href="{{ route('attendances.edit', $record) }}">Edit</a>
                                        <form class="ml-3 inline" method="POST" action="{{ route('attendances.destroy', $record) }}" onsubmit="return confirm('Hapus data kehadiran siswa ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link-danger">Hapus</button>
                                        </form>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                @elseif (auth()->user()->isAdmin())
                                    <a class="link-primary" href="{{ route('attendances.bulkCreate', ['bulk_search' => $student->full_name, 'att_date' => $attendanceDate->format('Y-m-d')]) }}">Input</a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="empty-state"><i data-lucide="clipboard-list" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada data siswa untuk filter ini.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($attendanceStudents->hasPages())
            <div class="pagination-wrap border-t border-line px-5 py-4">{{ $attendanceStudents->links() }}</div>
        @endif
    </div>
@endsection

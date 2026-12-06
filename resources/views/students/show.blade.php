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
    $attendanceBadges = [
        'Hadir' => 'badge-emerald',
        'Izin' => 'badge-sky',
        'Sakit' => 'badge-rose',
        'PKL' => 'badge-violet',
        'Dispensasi' => 'badge-amber',
        'Alfa' => 'bg-red-800 text-white',
        'Libur' => 'badge-neutral',
    ];
@endphp
<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('students.index') }}" class="link-primary inline-flex items-center gap-1.5">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali ke data siswa
        </a>
        @if (auth()->user()->isAdmin())
            <div class="flex items-center gap-2">
                @if ($student->user)
                    <form method="POST" action="{{ route('students.resetPassword', $student) }}" onsubmit="return confirm('Buat password sementara baru untuk siswa ini?')">
                        @csrf
                        <button class="btn btn-secondary btn-sm">Reset Password</button>
                    </form>
                @endif
                <a href="{{ route('students.edit', $student) }}" class="btn btn-secondary btn-sm">Edit</a>
                <form method="POST" action="{{ route('students.destroy', $student) }}" onsubmit="return confirm('Hapus data siswa ini?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger-soft btn-sm">Hapus</button>
                </form>
            </div>
        @endif
    </div>

    <div class="panel panel-pad mt-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-4">
                <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xl font-semibold text-brand-700 ring-1 ring-brand-600/15 ring-inset">
                    {{ strtoupper(substr($student->full_name, 0, 1)) }}
                </span>
                <div>
                    <p class="eyebrow">Profil Siswa</p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink">{{ $student->full_name }}</h1>
                    <p class="mt-0.5 text-sm text-muted">NIS {{ $student->nis }}</p>
                </div>
            </div>
            <span class="badge {{ $majorBadges[$student->major] ?? 'badge-brand' }}">{{ $student->major }}</span>
        </div>

        <dl class="mt-6 divide-y divide-line/70 border-t border-line">
            @foreach (['Kelas' => $student->class_level, 'Rombel' => $student->rombel, 'Jurusan' => $student->major, 'Telepon' => $student->phone ?: '-'] as $label => $value)
                <div class="flex items-center justify-between gap-4 py-3.5">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="text-sm font-medium text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    <div class="mt-5 space-y-5">
        @foreach ([
            ['title' => 'Piket Rayon', 'duties' => $rayonDuties, 'empty' => 'Belum ada jadwal piket rayon untuk siswa ini.'],
            ['title' => 'Piket Toilet', 'duties' => $toiletDuties, 'empty' => 'Belum ada jadwal piket toilet untuk siswa ini.'],
        ] as $section)
            <div class="panel overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="card-title">{{ $section['title'] }}</h2>
                    <p class="card-subtitle mt-0.5">Jadwal &amp; pelaksanaan piket minggu ini.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Hari Piket</th>
                                <th>Tanggal Pelaksanaan</th>
                                <th>Status Pelaksanaan</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($section['duties'] as $duty)
                                @php $status = $duty->current_execution?->status ?? 'Belum Piket'; @endphp
                                <tr>
                                    <td class="font-medium whitespace-nowrap text-ink">{{ $duty->day }}</td>
                                    <td class="whitespace-nowrap text-ink">{{ $duty->occurrence_date->translatedFormat('d M Y') }}</td>
                                    <td>
                                        <span class="badge {{ $executionBadges[$status] ?? 'badge-neutral' }}">{{ $status }}</span>
                                    </td>
                                    <td class="text-ink-soft">{{ $duty->current_execution?->notes ?: ($duty->notes ?: '-') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="empty-state"><i data-lucide="calendar-days" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>{{ $section['empty'] }}</span></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <div class="panel mt-5 overflow-hidden">
        <div class="border-b border-line px-5 py-4">
            <h2 class="card-title">Rekap Kehadiran Siswa</h2>
            <p class="card-subtitle mt-0.5">Persentase hadir {{ $attendancePercent }}% dari {{ $attendanceTotal }} catatan kehadiran.</p>
        </div>
        <div class="px-5 py-4">
            <div class="flex flex-wrap gap-2">
                @foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa', 'Libur'] as $category)
                    <span class="badge {{ $attendanceBadges[$category] }}">{{ $category }}: {{ $attendanceRecap[$category] ?? 0 }}</span>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kehadiran</th>
                        <th>Keterangan</th>
                        <th>Diinput Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentAttendances as $attendance)
                        <tr>
                            <td class="whitespace-nowrap text-ink">{{ $attendance->attendance_date->translatedFormat('d M Y') }}</td>
                            <td>
                                <span class="badge {{ $attendanceBadges[$attendance->category] ?? 'badge-neutral' }}">{{ $attendance->category }}</span>
                            </td>
                            <td class="text-ink-soft">{{ $attendance->notes ?: '-' }}</td>
                            <td class="text-ink-soft">{{ $attendance->recordedBy?->name ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty-state"><i data-lucide="calendar-days" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada catatan kehadiran untuk siswa ini.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

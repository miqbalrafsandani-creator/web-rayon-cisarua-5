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
@endphp
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Piket</p>
        <h1 class="page-title mt-1">Piket Rayon</h1>
        <p class="page-subtitle">Data siswa yang piket setiap hari dan file jadwal piket rayon.</p>
    </div>
    <a href="{{ route('duties.rayon.history') }}" class="btn btn-secondary">
        <i data-lucide="history" class="h-4 w-4"></i>
        Riwayat Piket
    </a>
</div>

@if (auth()->user()->isAdmin())
    <div class="panel mt-6 border-dashed border-brand-600/40 bg-brand-50/40 p-5 sm:p-6">
        <h2 class="card-title">Tambah Data Siswa Piket Rayon</h2>
        <p class="card-subtitle mt-1">Cari dan pilih siswa dari Data Siswa, lalu isi keterangan bila perlu.</p>
        @include('duties._student_form', ['action' => route('duties.rayon.student')])
    </div>
@endif

<div class="panel panel-pad mt-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="card-title">Rekap Pelaksanaan Piket</h3>
            <p class="card-subtitle mt-0.5">Ringkasan minggu {{ $weekStart->translatedFormat('d M Y') }} - {{ $weekEnd->translatedFormat('d M Y') }}</p>
        </div>
        @if (auth()->user()->isAdmin())
            <form method="POST" action="{{ route('duty-executions.markAll') }}" onsubmit="return confirm('Tandai semua siswa terjadwal pada tanggal ini sebagai Sudah Piket?')">
                @csrf
                <input type="hidden" name="type" value="rayon">
                <input type="hidden" name="execution_date" value="{{ $selectedDate->format('Y-m-d') }}">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i data-lucide="user-check" class="h-4 w-4"></i>
                    Tandai Semua Sudah Piket
                </button>
            </form>
        @endif
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-line border-t-4 border-t-brand-600 bg-paper p-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Total Jadwal</p>
                <i data-lucide="users" class="h-4 w-4 shrink-0 text-muted"></i>
            </div>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $dutyRecap['total'] }}</p>
        </div>
        <div class="rounded-xl border border-line border-t-4 border-t-emerald-500 bg-paper p-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Sudah Piket</p>
                <i data-lucide="user-check" class="h-4 w-4 shrink-0 text-muted"></i>
            </div>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $dutyRecap['Sudah Piket'] }}</p>
        </div>
        <div class="rounded-xl border border-line border-t-4 border-t-amber-500 bg-paper p-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Belum Piket</p>
                <i data-lucide="clock" class="h-4 w-4 shrink-0 text-muted"></i>
            </div>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $dutyRecap['Belum Piket'] }}</p>
        </div>
        <div class="rounded-xl border border-line border-t-4 border-t-sky-500 bg-paper p-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Izin</p>
                <i data-lucide="mail" class="h-4 w-4 shrink-0 text-muted"></i>
            </div>
            <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $dutyRecap['Izin'] }}</p>
        </div>
    </div>
</div>

<div class="panel mt-5">
    <div class="flex flex-col justify-between gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:px-6">
        <h2 class="card-title">Data Siswa Piket Rayon</h2>
        <form method="GET" action="{{ route('duties.rayon') }}" data-live-filter class="flex flex-wrap items-center gap-2">
            <select name="day" class="field w-auto">
                <option value="semua" @selected($selectedDay === '')>Semua Hari</option>
                @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $dayOption)
                    <option value="{{ $dayOption }}" @selected($selectedDay === $dayOption)>{{ $dayOption }}</option>
                @endforeach
            </select>
        </form>
    </div>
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
                    <th>Jadwal Piket</th>
                    <th>Tanggal Piket</th>
                    <th>Status Pelaksanaan</th>
                    <th>Keterangan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($studentDuties as $duty)
                    @php
                        $execution = $duty->current_execution;
                        $status = $execution?->status ?? 'Belum Piket';
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td class="font-medium whitespace-nowrap text-ink">{{ $duty->student?->full_name ?? $duty->members }}</td>
                        <td class="text-ink">{{ $duty->student?->nis ?? '-' }}</td>
                        <td class="text-ink">{{ $duty->student?->class_level ?? '-' }}</td>
                        <td>
                            @if ($duty->student)
                                <span class="badge {{ $majorBadges[$duty->student->major] ?? 'badge-brand' }}">{{ $duty->student->major }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-ink">{{ $duty->student?->rombel ?? $duty->rombel }}</td>
                        <td class="whitespace-nowrap text-ink">{{ $duty->day }}</td>
                        <td class="whitespace-nowrap text-ink">{{ $duty->occurrence_date->translatedFormat('d M Y') }}</td>
                        <td>
                            <span class="badge {{ $executionBadges[$status] ?? 'badge-neutral' }}">{{ $status }}</span>
                        </td>
                        <td class="text-ink-soft">{{ $execution?->notes ?: ($duty->notes ?: '-') }}</td>
                        <td>
                            @if (auth()->user()->isAdmin())
                                <div class="flex items-center gap-3">
                                    <a class="link-primary" href="{{ route('duties.edit', $duty) }}">Edit</a>
                                    <form class="inline" method="POST" action="{{ route('duties.destroy', $duty) }}" onsubmit="return confirm('Hapus data siswa piket ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="link-danger">Hapus</button>
                                    </form>
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="empty-state"><i data-lucide="user-plus" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada data siswa piket rayon.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="panel mt-5">
    <div class="border-b border-line px-5 py-4 sm:px-6">
        <h2 class="card-title">File Piket Rayon</h2>
    </div>
    <div class="p-5 sm:p-6 sm:pt-5">
        @if (auth()->user()->isAdmin())
            <form method="POST" action="{{ route('duties.rayon.upload') }}" enctype="multipart/form-data" class="rounded-xl border border-dashed border-brand-600/40 bg-brand-50/40 p-4">
                @csrf
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <input
                        id="rayonFile"
                        data-upload-input
                        type="file"
                        name="file"
                        accept=".xlsx,.xls,.csv,.ods,.pdf,.doc,.docx"
                        required
                        class="field-file w-full sm:flex-1"
                    >
                    <input
                        type="text"
                        name="rombel"
                        placeholder="Rombel (opsional, mis: XI-2)"
                        class="field sm:w-56"
                    >
                </div>
                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <input
                        type="text"
                        name="notes"
                        placeholder="Judul/Keterangan (opsional)"
                        class="field flex-1"
                    >
                    <button type="button" class="btn btn-secondary shrink-0" data-cancel-upload-form>Batal</button>
                    <button class="btn btn-primary shrink-0">
                        <i data-lucide="upload" class="h-4 w-4"></i>
                        Unggah File
                    </button>
                </div>
                <p class="mt-2.5 text-xs text-muted">XLSX, XLS, CSV, ODS, PDF, DOC, DOCX - maks 10 MB</p>
            </form>
        @endif

        <div class="mt-2 divide-y divide-line/70">
            @forelse ($fileDuties as $duty)
                @php
                    $ext = strtoupper(pathinfo($duty->file_name, PATHINFO_EXTENSION));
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
                            <p class="truncate font-semibold text-ink">{{ $duty->notes ?: $duty->members }}</p>
                            <p class="mt-0.5 truncate text-xs text-muted">
                                {{ $duty->file_name }} &bull;
                                {{ $duty->duty_date ? $duty->duty_date->translatedFormat('d M Y') : $duty->day }} &bull; {{ $duty->rombel }} &bull; {{ $duty->downloads_count ?? 0 }} unduhan
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-4 text-sm font-medium">
                        @if ($duty->is_active)
                            <span class="badge badge-brand">Aktif</span>
                        @endif
                        <a class="link-primary" href="{{ route('duties.download', $duty) }}">Unduh</a>
                        @if (auth()->user()->isAdmin())
                            <a class="link-action" href="{{ route('duties.edit', $duty) }}">Edit</a>
                            <form class="inline" method="POST" action="{{ route('duties.destroy', $duty) }}" onsubmit="return confirm('Hapus file piket rayon ini?')">
                                @csrf
                                @method('DELETE')
                                <button class="link-danger">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-muted"><i data-lucide="file-text" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i>Belum ada file piket rayon.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

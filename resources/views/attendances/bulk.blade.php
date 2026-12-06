@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Monitoring Harian</p>
        <h1 class="page-title mt-1">Input Kehadiran</h1>
        <p class="page-subtitle">Input kehadiran banyak siswa sekaligus berdasarkan tanggal dan kelompok siswa.</p>
    </div>
    <a href="{{ route('attendances.index', ['att_date' => $attendanceDate->format('Y-m-d')]) }}" data-bulk-cancel class="btn btn-secondary">
        <i data-lucide="arrow-left" class="h-4 w-4"></i>
        Kembali
    </a>
</div>

    @if (auth()->user()->isAdmin())
        <div class="panel mt-5 overflow-hidden" data-bulk-attendance>
            <div class="border-b border-line px-5 py-4 sm:px-6">
                <h3 class="card-title">Input Kehadiran</h3>
                <p class="card-subtitle mt-0.5">Pilih kelompok siswa berdasarkan kelas, jurusan, dan rombel, atur kehadirannya, lalu simpan sekaligus untuk tanggal {{ $attendanceDate->translatedFormat('l, d F Y') }}.</p>
            </div>

            <form method="GET" action="{{ route('attendances.bulkCreate') }}" data-live-filter class="grid gap-3 border-b border-line px-5 py-4 sm:grid-cols-2 sm:px-6 lg:grid-cols-6">
                <div class="relative lg:col-span-2">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
                    <input name="bulk_search" value="{{ request('bulk_search') }}" placeholder="Cari nama siswa atau NIS..." class="field pl-10" data-student-autocomplete data-endpoint="{{ route('students.search') }}">
                </div>
                <input type="date" name="att_date" value="{{ request('att_date', $attendanceDate->format('Y-m-d')) }}" class="field">
                <select name="bulk_class_level" class="field">
                    <option value="">Kelas</option>
                    @foreach (['X', 'XI', 'XII'] as $level)
                        <option value="{{ $level }}" @selected(request('bulk_class_level') === $level)>Kelas {{ $level }}</option>
                    @endforeach
                </select>
                <select name="bulk_major" class="field">
                    <option value="">Jurusan</option>
                    @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
                        <option value="{{ $major }}" @selected(request('bulk_major') === $major)>{{ $major }}</option>
                    @endforeach
                </select>
                <select name="bulk_rombel" class="field">
                    <option value="">Semua Rombel</option>
                    @foreach ($rombels as $rombel)
                        <option value="{{ $rombel }}" @selected(request('bulk_rombel') === $rombel)>{{ $rombel }}</option>
                    @endforeach
                </select>
                <div class="sm:col-span-2 lg:col-span-6">
                    <button type="submit" class="btn btn-ink">Tampilkan Siswa</button>
                </div>
            </form>

            <form method="POST" action="{{ route('attendances.bulk') }}" data-bulk-form onsubmit="return confirm('Simpan kehadiran massal untuk tanggal ini?')">
                @csrf
                <input type="hidden" name="attendance_date" value="{{ $attendanceDate->format('Y-m-d') }}">

                <div class="flex flex-wrap items-center gap-2 px-5 py-4 sm:px-6">
                    <button type="button" data-bulk-mark-all-hadir class="btn btn-secondary">
                        <i data-lucide="user-check" class="h-4 w-4"></i>
                        Tandai Semua Hadir
                    </button>
                    <select data-bulk-category class="field w-auto">
                        <option value="">Pilih kategori untuk yang dipilih</option>
                        @foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa'] as $bulkCategory)
                            <option value="{{ $bulkCategory }}">{{ $bulkCategory }}</option>
                        @endforeach
                    </select>
                    <button type="button" data-bulk-apply-selected class="btn btn-secondary">Terapkan ke yang Dipilih</button>
                    <p class="ml-auto text-sm text-muted">{{ $bulkStudents->count() }} siswa ditampilkan</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="w-12"><input type="checkbox" data-bulk-select-all class="h-4 w-4 rounded border-line accent-brand-700"></th>
                                <th class="w-14">No</th>
                                <th>Nama Siswa</th>
                                <th>NIS</th>
                                <th>Rombel</th>
                                <th>Kehadiran</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($bulkStudents as $student)
                                @php $record = $student->attendances->first(); @endphp
                                <tr>
                                    <td><input type="checkbox" data-bulk-checkbox class="h-4 w-4 rounded border-line accent-brand-700"></td>
                                    <td class="text-muted">{{ $loop->iteration }}</td>
                                    <td class="font-medium text-ink">{{ $student->full_name }}</td>
                                    <td class="text-ink">{{ $student->nis }}</td>
                                    <td class="text-ink">{{ $student->rombel }}</td>
                                    <td>
                                        <select name="attendances[{{ $student->id }}][category]" data-bulk-category-select class="field min-w-36">
                                            <option value="" @selected(! $record)>Belum Diisi</option>
                                            @foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa'] as $category)
                                                <option value="{{ $category }}" @selected($record?->category === $category)>{{ $category }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="attendances[{{ $student->id }}][notes]" value="{{ $record?->notes }}" placeholder="Keterangan (opsional)" class="field min-w-44">
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="empty-state"><i data-lucide="clipboard-list" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Tidak ada siswa untuk filter ini.</span></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4 sm:px-6">
                    <a href="{{ route('attendances.index', ['att_date' => $attendanceDate->format('Y-m-d')]) }}" data-bulk-cancel class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="save" class="h-4 w-4"></i>
                        Simpan Semua Kehadiran
                    </button>
                </div>
            </form>
        </div>
    @endif

@endsection

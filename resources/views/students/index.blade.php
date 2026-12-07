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
        <p class="page-subtitle">Kelola data siswa {{ app(\App\Support\CurrentRayon::class)->get()?->name ?? 'rayon aktif' }}.</p>
    </div>
    @if (auth()->user()->isAdmin())
        <a href="{{ route('students.create') }}" class="btn btn-primary">
            <i data-lucide="plus" class="h-4 w-4"></i>
            Tambah Siswa
        </a>
    @endif
</div>

<form method="GET" action="{{ route('students.index') }}" class="panel mt-6 grid gap-3 p-4 md:grid-cols-6">
    <div class="relative md:col-span-3">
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
    <div class="flex gap-2 md:col-span-2">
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
                            @if ($student->user)
                                @if ($student->user->isAccountActive())
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"></span>
                                        <span class="badge badge-emerald">Aktif</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-2 w-2 shrink-0 rounded-full bg-rose-500"></span>
                                        <span class="badge badge-rose">Dinonaktifkan</span>
                                    </span>
                                @endif
                                <p class="table-subtext">@ {{ $student->user->username ?? $student->nis }}</p>
                            @else
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-stone-300"></span>
                                    <span class="badge badge-neutral">Belum Dibuat</span>
                                </span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if (auth()->user()->isAdmin())
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a class="btn btn-secondary btn-sm" href="{{ route('students.show', $student) }}">Detail</a>
                                    <a class="btn btn-secondary btn-sm" href="{{ route('students.edit', $student) }}">Edit</a>
                                    <form class="inline" method="POST" action="{{ route('students.destroy', $student) }}" onsubmit="return confirm('Hapus data siswa ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-danger-soft btn-sm">Hapus</button>
                                    </form>
                                </div>
                                @if ($student->user)
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        <form method="POST" action="{{ route('students.resetPassword', $student) }}" onsubmit="return confirm('Buat password sementara baru untuk siswa ini?')">
                                            @csrf
                                            <button class="btn btn-secondary btn-sm">Reset Password</button>
                                        </form>
                                        <form method="POST" action="{{ route('students.accounts.toggle', $student) }}">
                                            @csrf
                                            <button class="btn {{ $student->user->isAccountActive() ? 'btn-danger-soft' : 'btn-secondary' }} btn-sm">{{ $student->user->isAccountActive() ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                    </div>
                                @else
                                    <form method="POST" action="{{ route('students.accounts.store', $student) }}" class="mt-1.5">
                                        @csrf
                                        <button class="btn btn-primary btn-sm">Buat Akun</button>
                                    </form>
                                @endif
                            @else
                                <a class="link-action" href="{{ route('students.show', $student) }}">Detail</a>
                            @endif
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

@if (auth()->user()->isAdmin())
    <section class="panel mt-5 overflow-hidden">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="card-title">Manajemen Akun Siswa</h2>
            <p class="card-subtitle mt-0.5">{{ $unaccountedStudents->count() }} siswa belum memiliki akun. Buat akunnya sekaligus di sini.</p>
        </div>

        @if (session('generatedAccounts'))
            <div class="border-b border-amber-300 bg-amber-50 px-5 py-4 sm:px-6">
                <p class="text-sm font-semibold text-amber-900">Informasi akun sementara — simpan sekarang, password hanya tampil sekali ini.</p>
                <div class="mt-3 overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nama Siswa</th>
                                <th>Username</th>
                                <th>Password Sementara</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (session('generatedAccounts') as $account)
                                <tr>
                                    <td class="font-medium whitespace-nowrap text-ink">{{ $account['name'] }}</td>
                                    <td class="text-ink">{{ $account['username'] }}</td>
                                    <td class="font-mono text-ink">{{ $account['password'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <form method="GET" action="{{ route('students.index') }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4 sm:px-6">
            <select name="acc_class_level" class="field w-auto">
                <option value="">Semua Angkatan</option>
                @foreach (['X', 'XI', 'XII'] as $level)
                    <option value="{{ $level }}" @selected(request('acc_class_level') === $level)>Angkatan {{ $level }}</option>
                @endforeach
            </select>
            <select name="acc_major" class="field w-auto">
                <option value="">Semua Jurusan</option>
                @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
                    <option value="{{ $major }}" @selected(request('acc_major') === $major)>{{ $major }}</option>
                @endforeach
            </select>
            <select name="acc_rombel" class="field w-auto">
                <option value="">Semua Rombel</option>
                @foreach ($rombels as $rombel)
                    <option value="{{ $rombel }}" @selected(request('acc_rombel') === $rombel)>{{ $rombel }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-ink">Filter</button>
        </form>

        <form method="POST" action="{{ route('students.accounts.generate') }}" onsubmit="return confirm('Buat akun untuk siswa yang dipilih?')">
            @csrf
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="w-12"><input type="checkbox" data-account-select-all class="h-4 w-4 rounded border-line accent-brand-700"></th>
                            <th>Nama Siswa</th>
                            <th>Username (NIS)</th>
                            <th>Kelas</th>
                            <th>Jurusan</th>
                            <th>Rombel</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($unaccountedStudents as $unaccounted)
                            <tr>
                                <td><input type="checkbox" name="student_ids[]" value="{{ $unaccounted->id }}" data-account-checkbox class="h-4 w-4 rounded border-line accent-brand-700"></td>
                                <td class="font-medium whitespace-nowrap text-ink">{{ $unaccounted->full_name }}</td>
                                <td class="text-ink">{{ $unaccounted->nis }}</td>
                                <td class="text-ink">{{ $unaccounted->class_level }}</td>
                                <td>
                                    <span class="badge {{ $majorBadges[$unaccounted->major] ?? 'badge-brand' }}">{{ $unaccounted->major }}</span>
                                </td>
                                <td class="text-ink">{{ $unaccounted->rombel }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="empty-state"><i data-lucide="key-round" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Semua siswa pada filter ini sudah memiliki akun.</span></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4 sm:px-6">
                <p class="text-sm text-muted">Username menggunakan NIS siswa; password sementara wajib diganti pada login pertama.</p>
                <button type="submit" class="btn btn-primary">
                    <i data-lucide="key-round" class="h-4 w-4"></i>
                    Generate Akun
                </button>
            </div>
        </form>
    </section>
@endif

@endsection

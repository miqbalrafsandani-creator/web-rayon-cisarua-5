@extends('layouts.app')

@section('content')
@php
    $rayonOptions = auth()->user()->isGlobalOperator()
        ? \App\Models\Rayon::query()->where('is_active', true)->orderByRaw('LENGTH(name) ASC, name ASC')->get(['id', 'name'])
        : collect();
@endphp
<nav class="flex flex-wrap items-center gap-1.5 text-sm" aria-label="Breadcrumb">
    <a href="{{ route('users.index') }}" class="link-primary inline-flex items-center gap-1.5">
        <i data-lucide="arrow-left" class="h-4 w-4"></i>
        Kelola Akun
    </a>
    @if ($rayon->rayonGroup)
        <span class="text-muted">&sol;</span>
        <a href="{{ route('users.group', $rayon->rayonGroup) }}" class="link-primary">{{ $rayon->rayonGroup->name }}</a>
    @endif
    <span class="text-muted">&sol;</span>
    <span class="font-medium text-ink">{{ $rayon->name }}</span>
</nav>

<div class="mt-4 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Pengelolaan Akun</p>
        <h1 class="page-title mt-1">{{ $rayon->name }}</h1>
        <p class="page-subtitle">{{ $users->total() }} akun pada rayon ini.</p>
    </div>
    <button type="button" id="toggle-add-student-account" class="btn btn-primary" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" aria-controls="add-student-account-form">
        <i data-lucide="user-plus" class="h-4 w-4"></i>
        Tambah Akun Siswa
    </button>
</div>

@php
    $oldStudent = old('student_id')
        ? \App\Models\Student::query()->with('rayon')->forRayon($rayon->id)->find(old('student_id'))
        : null;
@endphp
<div id="add-student-account-form" class="panel panel-pad mt-5 {{ $errors->any() ? '' : 'hidden' }}">
    <h2 class="card-title">Tambah Akun Siswa — {{ $rayon->name }}</h2>
    <p class="card-subtitle mt-1">Cari siswa pada rayon ini, lalu isi email dan password sementara akunnya. Akun baru wajib diganti saat login pertama.</p>
    <form method="POST" action="{{ route('users.rayon.storeStudent', $rayon) }}" class="mt-5 grid gap-4 sm:grid-cols-2">
        @csrf
        <div id="student-picker-fields" class="sm:col-span-2">
            <label for="student-search" class="field-label">Cari Siswa</label>
            <div class="relative">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
                <input id="student-search" type="text" autocomplete="off" value="{{ $oldStudent?->full_name }}" placeholder="Masukkan nama atau NIS siswa" class="field pl-10" data-endpoint="{{ route('users.studentSearch', ['rayon_id' => $rayon->id]) }}">
                <div id="student-search-results" class="absolute z-20 mt-1.5 hidden max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-white py-1.5 shadow-panel"></div>
            </div>
            <p id="student-search-status" class="field-hint">Ketik minimal 2 karakter untuk mencari siswa.</p>
            <div id="selected-student" class="mt-3 {{ $oldStudent ? 'flex' : 'hidden' }} items-center justify-between gap-3 rounded-lg border border-line bg-brand-50/60 px-4 py-3">
                <div class="min-w-0">
                    <p id="selected-student-name" class="font-medium text-ink">{{ $oldStudent?->full_name }}</p>
                    <p id="selected-student-detail" class="mt-0.5 text-[13px] text-muted">@if ($oldStudent)NIS {{ $oldStudent->nis }} &bull; Kelas {{ $oldStudent->class_level }} &bull; {{ $oldStudent->major }} {{ $oldStudent->rombel }} &bull; {{ $oldStudent->rayon?->name }}@endif</p>
                </div>
                <button type="button" id="clear-student-selection" class="link-action shrink-0">Ganti siswa</button>
            </div>
            <input type="hidden" name="student_id" id="student-id-input" value="{{ $oldStudent?->id }}">
            @error('student_id')
                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="rayon-student-email" class="field-label">Email</label>
            <input id="rayon-student-email" type="email" name="email" required value="{{ old('email') }}" class="field" placeholder="email@contoh.sch.id">
        </div>
        <div>
            <label for="rayon-student-username" class="field-label">Username <span class="text-muted">(opsional; kosong = NIS)</span></label>
            <input id="rayon-student-username" name="username" value="{{ old('username') }}" class="field" placeholder="Username login">
        </div>
        <div>
            <label for="rayon-student-password" class="field-label">Password Sementara</label>
            <input id="rayon-student-password" type="password" name="password" required minlength="8" autocomplete="new-password" class="field">
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="btn btn-primary">
                <i data-lucide="user-plus" class="h-4 w-4"></i>
                Tambah Akun
            </button>
        </div>
    </form>
</div>

<div class="panel mt-6 overflow-hidden">
    <div class="flex flex-col justify-between gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:px-6">
        <h2 class="card-title">Daftar Akun {{ $rayon->name }}</h2>
        <form method="GET" action="{{ route('users.rayon', $rayon) }}" class="flex flex-wrap items-center gap-2">
            <div class="relative">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
                <input name="q" value="{{ request('q') }}" placeholder="Cari nama, email, username, NIS..." class="field w-full pl-10 sm:w-72">
            </div>
            <button type="submit" class="btn btn-ink shrink-0">Cari</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Rayon</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td class="font-medium text-ink">{{ $user->name }}</td>
                        <td class="text-ink">{{ $user->email }}</td>
                        <td><span class="badge badge-brand">{{ $user->role }}</span></td>
                        <td class="text-ink">{{ $user->rayon?->name ?? '-' }}</td>
                        <td>
                            <span class="badge {{ $user->isAccountActive() ? 'badge-emerald' : 'badge-neutral' }}">{{ $user->account_status ?? 'Aktif' }}</span>
                        </td>
                        <td>
                            @can('update', $user)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if (! $user->isStudent() || auth()->user()->isSuperAdmin())
                                        <details>
                                            <summary class="btn btn-secondary btn-sm cursor-pointer list-none [&::-webkit-details-marker]:hidden">Edit</summary>
                                            <form method="POST" action="{{ route('users.update', $user) }}" class="mt-2 w-64 space-y-3 rounded-xl border border-line bg-white p-4 shadow-panel">
                                                @csrf
                                                @method('PUT')
                                                <div>
                                                    <label for="edit-user-name-{{ $user->id }}" class="field-label">Nama</label>
                                                    <input id="edit-user-name-{{ $user->id }}" name="name" required value="{{ old('name', $user->name) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-user-email-{{ $user->id }}" class="field-label">Email</label>
                                                    <input id="edit-user-email-{{ $user->id }}" type="email" name="email" required value="{{ old('email', $user->email) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-user-username-{{ $user->id }}" class="field-label">Username <span class="text-muted">(opsional)</span></label>
                                                    <input id="edit-user-username-{{ $user->id }}" name="username" value="{{ old('username', $user->username) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-user-nis-{{ $user->id }}" class="field-label">NIS <span class="text-muted">(opsional)</span></label>
                                                    <input id="edit-user-nis-{{ $user->id }}" name="nis" value="{{ old('nis', $user->nis) }}" class="field">
                                                </div>
                                                @if ($user->role === 'admin')
                                                    <div>
                                                        <label for="edit-user-rayon-{{ $user->id }}" class="field-label">Rayon</label>
                                                        <select id="edit-user-rayon-{{ $user->id }}" name="rayon_id" required class="field">
                                                            @foreach ($rayonOptions as $rayonOption)
                                                                <option value="{{ $rayonOption->id }}" @selected((string) old('rayon_id', $user->rayon_id) === (string) $rayonOption->id)>{{ $rayonOption->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                @endif
                                                <button type="submit" class="btn btn-primary btn-sm w-full">Simpan Perubahan</button>
                                            </form>
                                        </details>
                                    @endif
                                    <form method="POST" action="{{ route('users.resetPassword', $user) }}" onsubmit="return confirm('Buat password sementara baru untuk akun ini? Pemilik akun harus menggantinya saat login berikutnya.')">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Reset Password</button>
                                    </form>
                                    <form method="POST" action="{{ route('users.toggleStatus', $user) }}" onsubmit="return confirm('{{ $user->isAccountActive() ? 'Nonaktifkan akun ini? Pengguna tidak dapat login sampai diaktifkan kembali.' : 'Aktifkan kembali akun ini?' }}')">
                                        @csrf
                                        <button type="submit" class="btn {{ $user->isAccountActive() ? 'btn-danger-soft' : 'btn-secondary' }} btn-sm">{{ $user->isAccountActive() ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty-state"><i data-lucide="users" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada akun pada rayon ini.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($users->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $users->links() }}</div>
    @endif
</div>
@endsection

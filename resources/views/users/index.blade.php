@extends('layouts.app')

@section('content')
@php
    $rayonOptions = auth()->user()->isGlobalOperator()
        ? \App\Models\Rayon::query()->where('is_active', true)->orderByRaw('LENGTH(name) ASC, name ASC')->get(['id', 'name'])
        : collect();
@endphp
<div>
    <p class="eyebrow">Pengelolaan Akun</p>
    <h1 class="page-title mt-1">Akun Pengguna</h1>
    <p class="page-subtitle">Pilih rayon untuk melihat dan mengelola akun pada rayon tersebut.</p>
</div>

<div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($groups as $group)
        <a href="{{ route('users.group', $group) }}" class="panel flex items-center justify-between gap-3 px-4 py-3.5 transition hover:border-brand-600/40 hover:shadow-panel">
            <span class="font-semibold text-ink">{{ $group->name }}</span>
            <i data-lucide="arrow-right" class="h-4 w-4 shrink-0 text-muted"></i>
        </a>
    @empty
        <div class="panel sm:col-span-2 lg:col-span-3">
            <div class="empty-block">
                <i data-lucide="map" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i>
                <span>Belum ada kelompok rayon yang tersedia.</span>
            </div>
        </div>
    @endforelse
</div>

@if ($ungroupedRayons->isNotEmpty())
    <div class="mt-8">
        <h2 class="card-title">Rayon Lainnya</h2>
        <p class="card-subtitle mt-0.5">Rayon yang belum masuk kelompok mana pun.</p>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($ungroupedRayons as $rayon)
            @include('users._rayon-card', ['rayon' => $rayon])
        @endforeach
    </div>
@endif

@if (auth()->user()->isSuperAdmin())
    <div class="panel mt-6 overflow-hidden">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="card-title">Akun Siswa Belum Memiliki Rayon</h2>
            <p class="card-subtitle mt-0.5">Akun berikut belum memiliki rayon dan belum tertaut data siswa. Tetapkan rayon hanya setelah identitas pemilik akun diverifikasi.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>Status Rayon</th>
                        <th>Tetapkan Rayon</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orphanUsers as $orphan)
                        <tr>
                            <td class="font-medium text-ink">{{ $orphan->name }}</td>
                            <td class="text-ink">{{ $orphan->email }}</td>
                            <td><span class="badge badge-amber">Belum ditetapkan</span></td>
                            <td>
                                <form method="POST" action="{{ route('users.assignRayon', $orphan) }}" class="flex flex-wrap items-center gap-2" onsubmit="return confirm('Tetapkan rayon ini ke akun tersebut? Penetapan rayon tidak menghubungkan akun dengan data siswa.')">
                                    @csrf
                                    <select name="rayon_id" required class="field w-auto">
                                        <option value="">Pilih rayon aktif</option>
                                        @foreach ($activeRayons as $rayon)
                                            <option value="{{ $rayon->id }}">{{ $rayon->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Tetapkan Rayon</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty-state"><i data-lucide="user-x" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Tidak ada akun tanpa rayon yang menunggu penetapan.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

@if (auth()->user()->isSuperAdmin())
    <div class="panel mt-6 overflow-hidden">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="card-title">Akun Operator Global</h2>
            <p class="card-subtitle mt-0.5">Akun Super Admin dan Admin Pusat tidak terikat pada satu rayon tertentu.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($operatorUsers as $user)
                        <tr>
                            <td class="font-medium text-ink">{{ $user->name }}</td>
                            <td class="text-ink">{{ $user->email }}</td>
                            <td><span class="badge badge-brand">{{ $user->role }}</span></td>
                            <td>
                                <span class="badge {{ $user->isAccountActive() ? 'badge-emerald' : 'badge-neutral' }}">{{ $user->account_status ?? 'Aktif' }}</span>
                            </td>
                            <td>
                                @can('update', $user)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <details>
                                            <summary class="btn btn-secondary btn-sm cursor-pointer list-none [&::-webkit-details-marker]:hidden">Edit</summary>
                                            <form method="POST" action="{{ route('users.update', $user) }}" class="mt-2 w-64 space-y-3 rounded-xl border border-line bg-white p-4 shadow-panel">
                                                @csrf
                                                @method('PUT')
                                                <div>
                                                    <label for="edit-operator-name-{{ $user->id }}" class="field-label">Nama</label>
                                                    <input id="edit-operator-name-{{ $user->id }}" name="name" required value="{{ old('name', $user->name) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-operator-email-{{ $user->id }}" class="field-label">Email</label>
                                                    <input id="edit-operator-email-{{ $user->id }}" type="email" name="email" required value="{{ old('email', $user->email) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-operator-username-{{ $user->id }}" class="field-label">Username <span class="text-muted">(opsional)</span></label>
                                                    <input id="edit-operator-username-{{ $user->id }}" name="username" value="{{ old('username', $user->username) }}" class="field">
                                                </div>
                                                <div>
                                                    <label for="edit-operator-nis-{{ $user->id }}" class="field-label">NIS <span class="text-muted">(opsional)</span></label>
                                                    <input id="edit-operator-nis-{{ $user->id }}" name="nis" value="{{ old('nis', $user->nis) }}" class="field">
                                                </div>
                                                <button type="submit" class="btn btn-primary btn-sm w-full">Simpan Perubahan</button>
                                            </form>
                                        </details>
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
                            <td colspan="5" class="empty-state"><i data-lucide="users" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada akun operator global.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

@if (auth()->user()->canManageRayon())
    <div class="panel panel-pad mt-5">
        <h2 class="card-title">Tambah Akun Pengguna</h2>
        <p class="card-subtitle">Akun baru wajib mengganti password sementara saat login pertama. Sampaikan password tersebut secara aman kepada pemilik akun.</p>
        <form method="POST" action="{{ route('users.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
            @csrf
            <div>
                <label for="new-user-role" class="field-label">Role</label>
                <select id="new-user-role" name="role" required class="field">
                    <option value="student" @selected(old('role') === 'student')>Akun Siswa</option>
                    @can('createSuperAdmin', \App\Models\User::class)
                        <option value="super_admin" @selected(old('role') === 'super_admin')>Super Admin</option>
                    @endcan
                    @can('createCentralAdmin', \App\Models\User::class)
                        <option value="central_admin" @selected(old('role') === 'central_admin')>Admin Pusat</option>
                    @endcan
                    @can('createRayonAdmin', \App\Models\User::class)
                        <option value="admin" @selected(old('role', 'admin') === 'admin')>Admin Rayon</option>
                    @endcan
                </select>
            </div>
            @php
                $oldStudent = old('student_id')
                    ? \App\Models\Student::query()
                        ->with('rayon')
                        ->when(auth()->user()->isRayonAdmin(), fn ($query) => $query->where('rayon_id', auth()->user()->rayon_id))
                        ->find(old('student_id'))
                    : null;
            @endphp
            <div id="student-picker-fields" class="sm:col-span-2 {{ old('role') === 'student' ? '' : 'hidden' }}">
                <label for="student-search" class="field-label">Cari Siswa</label>
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
                    <input id="student-search" type="text" autocomplete="off" value="{{ $oldStudent?->full_name }}" placeholder="Masukkan nama atau NIS siswa" class="field pl-10" data-endpoint="{{ route('users.studentSearch') }}">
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
            </div>
            <div data-manual-identity class="{{ old('role') === 'student' ? 'hidden' : '' }}">
                <label for="new-user-name" class="field-label">Nama</label>
                <input id="new-user-name" name="name" required value="{{ old('name') }}" class="field" placeholder="Nama lengkap">
            </div>
            <div>
                <label for="new-user-email" class="field-label">Email</label>
                <input id="new-user-email" type="email" name="email" required value="{{ old('email') }}" class="field" placeholder="email@contoh.sch.id">
            </div>
            <div>
                <label for="new-user-username" class="field-label">Username <span class="text-muted">(opsional; untuk siswa kosong = NIS)</span></label>
                <input id="new-user-username" name="username" value="{{ old('username') }}" class="field" placeholder="Username login">
            </div>
            <div data-manual-identity class="{{ old('role') === 'student' ? 'hidden' : '' }}">
                <label for="new-user-nis" class="field-label">NIS <span class="text-muted">(opsional)</span></label>
                <input id="new-user-nis" name="nis" value="{{ old('nis') }}" class="field" placeholder="Nomor induk siswa">
            </div>
            <div>
                <label for="new-user-password" class="field-label">Password Sementara</label>
                <input id="new-user-password" type="password" name="password" required minlength="8" autocomplete="new-password" class="field">
            </div>
            <div data-manual-identity class="sm:col-span-2 {{ old('role') === 'student' ? 'hidden' : '' }}">
                <label for="new-user-rayon" class="field-label">Rayon <span class="text-muted">(wajib untuk Admin Rayon; kosongkan untuk Super Admin/Admin Pusat)</span></label>
                <select id="new-user-rayon" name="rayon_id" class="field">
                    <option value="">Tidak ada rayon</option>
                    @foreach ($rayonOptions as $rayonOption)
                        <option value="{{ $rayonOption->id }}" @selected((string) old('rayon_id') === (string) $rayonOption->id)>{{ $rayonOption->name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($errors->has('student_id'))
                <p class="text-sm text-red-600 sm:col-span-2">{{ $errors->first('student_id') }}</p>
            @endif
            <div class="sm:col-span-2">
                <button type="submit" class="btn btn-primary">
                    <i data-lucide="user-plus" class="h-4 w-4"></i>
                    Tambah Akun
                </button>
            </div>
        </form>
    </div>
@endif

@endsection

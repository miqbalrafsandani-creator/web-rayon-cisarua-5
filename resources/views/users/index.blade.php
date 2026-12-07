@extends('layouts.app')

@section('content')
<div>
    <p class="eyebrow">Pengelolaan Akun</p>
    <h1 class="page-title mt-1">Akun Pengguna</h1>
    <p class="page-subtitle">Kelola akun pengguna berdasarkan kewenangan Anda.</p>
</div>

@if (auth()->user()->isSuperAdmin())
    <div class="panel mt-6 overflow-hidden">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="card-title">Akun Siswa Belum Berayor</h2>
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
                            <td colspan="4" class="empty-state"><i data-lucide="user-x" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Tidak ada akun yatim yang menunggu penetapan.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="panel mt-5 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Rayon</th>
                    <th>Status</th>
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
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty-state"><i data-lucide="users" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada data pengguna.</span></td>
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

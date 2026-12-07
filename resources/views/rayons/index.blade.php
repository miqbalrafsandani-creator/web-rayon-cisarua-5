@extends('layouts.app')

@section('content')
<div>
    <p class="eyebrow">Pengelolaan Platform</p>
    <h1 class="page-title mt-1">Daftar Rayon</h1>
    <p class="page-subtitle">Kelola rayon dalam platform RAYONKU.</p>
</div>

<form method="POST" action="{{ route('rayons.store') }}" class="panel panel-pad mt-6">
    @csrf
    <h2 class="card-title">Tambah Rayon</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <div>
            <label class="field-label" for="name">Nama Rayon</label>
            <input id="name" name="name" value="{{ old('name') }}" required class="field" placeholder="Nama rayon">
            @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="code">Kode Rayon</label>
            <input id="code" name="code" value="{{ old('code') }}" required class="field" placeholder="contoh: cisarua-6">
            @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="md:col-span-2">
            <label class="field-label" for="description">Keterangan</label>
            <textarea id="description" name="description" rows="2" class="field" placeholder="Keterangan rayon (opsional)">{{ old('description') }}</textarea>
            @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
    </div>
    <label class="mt-4 flex items-center gap-2 text-sm text-ink-soft">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-line accent-brand-700" @checked(old('is_active', '1'))>
        Rayon aktif
    </label>
    <div class="mt-5">
        <button type="submit" class="btn btn-primary">Tambah Rayon</button>
    </div>
</form>

<div class="panel mt-5 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Kode</th>
                    <th>Keterangan</th>
                    <th>Siswa</th>
                    <th>Pengguna</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rayons as $rayon)
                    <tr>
                        <td class="font-medium text-ink">{{ $rayon->name }}</td>
                        <td class="text-ink">{{ $rayon->code }}</td>
                        <td class="text-ink-soft">{{ $rayon->description ?: '-' }}</td>
                        <td class="text-ink">{{ $rayon->students_count }}</td>
                        <td class="text-ink">{{ $rayon->users_count }}</td>
                        <td>
                            <span class="badge {{ $rayon->is_active ? 'badge-emerald' : 'badge-neutral' }}">{{ $rayon->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-2">
                                <details>
                                    <summary class="btn btn-secondary btn-sm cursor-pointer">Edit</summary>
                                    <form method="POST" action="{{ route('rayons.update', $rayon) }}" class="mt-3 grid min-w-56 gap-3">
                                        @csrf
                                        @method('PUT')
                                        <div>
                                            <label class="field-label">Nama Rayon</label>
                                            <input name="name" value="{{ $rayon->name }}" required class="field">
                                        </div>
                                        <div>
                                            <span class="field-label">Kode Rayon</span>
                                            <p class="text-sm text-muted">{{ $rayon->code }} <span class="text-xs">(tidak dapat diubah)</span></p>
                                        </div>
                                        <div>
                                            <label class="field-label">Keterangan</label>
                                            <textarea name="description" rows="2" class="field">{{ $rayon->description }}</textarea>
                                        </div>
                                        <label class="flex items-center gap-2 text-sm text-ink-soft">
                                            <input type="hidden" name="is_active" value="0">
                                            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-line accent-brand-700" @checked($rayon->is_active)>
                                            Rayon aktif
                                        </label>
                                        <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route('rayons.destroy', $rayon) }}" onsubmit="return confirm('Hapus rayon ini? Rayon yang masih memiliki data terkait tidak dapat dihapus.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty-state"><i data-lucide="map" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada data rayon.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rayons->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $rayons->links() }}</div>
    @endif
</div>
@endsection

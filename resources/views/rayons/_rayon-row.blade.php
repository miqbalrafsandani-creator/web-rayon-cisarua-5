<li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3">
    <div class="min-w-0">
        <p class="font-medium text-ink">{{ $rayon->name }}</p>
        <p class="mt-0.5 text-xs text-muted">{{ $rayon->code }}{{ $rayon->description ? ' &bull; '.$rayon->description : '' }} &bull; {{ $rayon->students_count }} siswa &bull; {{ $rayon->users_count }} pengguna</p>
    </div>
    <div class="flex items-center gap-2">
        <span class="badge shrink-0 {{ $rayon->is_active ? 'badge-emerald' : 'badge-neutral' }}">{{ $rayon->is_active ? 'Aktif' : 'Nonaktif' }}</span>
        <details>
            <summary class="btn btn-secondary btn-sm cursor-pointer">Edit</summary>
            <form method="POST" action="{{ route('rayons.update', $rayon) }}" class="mt-2 grid w-64 gap-3 rounded-xl border border-line bg-white p-4 shadow-panel">
                @csrf
                @method('PUT')
                <div>
                    <label for="edit-rayon-name-{{ $rayon->id }}" class="field-label">Nama Rayon</label>
                    <input id="edit-rayon-name-{{ $rayon->id }}" name="name" value="{{ $rayon->name }}" required class="field">
                </div>
                <div>
                    <span class="field-label">Kode Rayon</span>
                    <p class="text-sm text-muted">{{ $rayon->code }} <span class="text-xs">(tidak dapat diubah)</span></p>
                </div>
                <div>
                    <label for="edit-rayon-group-{{ $rayon->id }}" class="field-label">Kelompok Rayon</label>
                    <select id="edit-rayon-group-{{ $rayon->id }}" name="rayon_group_id" class="field">
                        <option value="">Tanpa kelompok</option>
                        @foreach ($rayonGroupOptions as $option)
                            <option value="{{ $option->id }}" @selected((string) $rayon->rayon_group_id === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="edit-rayon-description-{{ $rayon->id }}" class="field-label">Keterangan</label>
                    <textarea id="edit-rayon-description-{{ $rayon->id }}" name="description" rows="2" class="field">{{ $rayon->description }}</textarea>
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
</li>

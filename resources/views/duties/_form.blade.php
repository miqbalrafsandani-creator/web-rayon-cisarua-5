<input type="hidden" name="type" value="{{ old('type', $duty->type ?? ($defaultType ?? 'rayon')) }}">

<div class="space-y-5">
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label">Hari</label>
            <select name="day" class="field">
                @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $day)
                    <option @selected(old('day', $duty->day ?? '') === $day)>{{ $day }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label">Tanggal (opsional)</label>
            <input type="date" name="duty_date" value="{{ old('duty_date', isset($duty) && $duty->duty_date ? $duty->duty_date->format('Y-m-d') : '') }}" class="field">
        </div>
    </div>
    <div>
        <label class="field-label">Rombel</label>
        <input name="rombel" value="{{ old('rombel', $duty->rombel ?? '') }}" required class="field" placeholder="Contoh: XI-2">
    </div>
    <div>
        <label class="field-label">Nama Siswa / Anggota</label>
        <textarea name="members" required rows="3" class="field">{{ old('members', $duty->members ?? '') }}</textarea>
    </div>
    <div>
        <label class="field-label">Tugas Piket</label>
        <select name="duty_task" class="field">
            <option value="">Pilih tugas piket</option>
            @foreach (\App\Models\DutySchedule::TASKS as $task)
                <option value="{{ $task }}" @selected(old('duty_task', $duty->duty_task ?? (isset($duty) && in_array($duty->notes, \App\Models\DutySchedule::TASKS, true) ? $duty->notes : null)) === $task)>{{ $task }}</option>
            @endforeach
        </select>
    </div>
    <label class="flex items-center gap-2.5 text-sm text-ink">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $duty->is_active ?? true)) class="h-4 w-4 rounded border-line accent-brand-700">
        Aktif
    </label>
</div>
<div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
    <a href="{{ url()->previous() }}" class="btn btn-secondary">Batal</a>
    <button class="btn btn-primary">{{ $buttonText }}</button>
</div>

<div class="space-y-5">
    <div>
        <label class="field-label">Hari</label>
        <select name="day" required class="field">
            @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $day)
                <option value="{{ $day }}" @selected(old('day', $duty->day) === $day)>{{ $day }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="field-label">Nama Siswa</label>
        @include('duties._student_picker')
    </div>
    <div>
        <label class="field-label">Tugas Piket</label>
        <select name="duty_task" required class="field">
            <option value="">Pilih tugas piket</option>
            @foreach (\App\Models\DutySchedule::TASKS as $task)
                <option value="{{ $task }}" @selected(old('duty_task', $duty->duty_task ?: (in_array($duty->notes, \App\Models\DutySchedule::TASKS, true) ? $duty->notes : null)) === $task)>{{ $task }}</option>
            @endforeach
        </select>
    </div>
    <div class="border-t border-line pt-5">
        <h3 class="card-title">Status Pelaksanaan Piket</h3>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label class="field-label">Tanggal Pelaksanaan</label>
                <input type="date" name="execution_date" value="{{ old('execution_date', $executionDate->format('Y-m-d')) }}" class="field">
            </div>
            <div>
                <label class="field-label">Status Pelaksanaan</label>
                <select name="execution_status" class="field">
                    <option value="" @selected(old('execution_status', $execution?->status) === null)>Belum Diisi</option>
                    @foreach (\App\Models\DutyExecution::STATUSES as $status)
                        <option value="{{ $status }}" @selected(old('execution_status', $execution?->status) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-4">
            <label class="field-label">Keterangan Pelaksanaan (opsional)</label>
            <input type="text" name="execution_notes" value="{{ old('execution_notes', $execution?->notes) }}" placeholder="Keterangan pelaksanaan piket..." class="field">
        </div>
    </div>
    <label class="flex items-center gap-2.5 text-sm text-ink">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $duty->is_active)) class="h-4 w-4 rounded border-line accent-brand-700">
        Aktif
    </label>
</div>
<div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
    <a href="{{ route('duties.'.$duty->type) }}" class="btn btn-secondary">Batal</a>
    <button class="btn btn-primary">{{ $buttonText }}</button>
</div>

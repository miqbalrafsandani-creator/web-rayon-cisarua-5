<form method="POST" action="{{ $action }}" class="mt-4 space-y-4">
    @csrf
    <div class="grid gap-4 md:grid-cols-12">
        <div class="md:col-span-3">
            <label class="field-label">Hari</label>
            <select name="day" required class="field">
                @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $day)
                    <option value="{{ $day }}" @selected(old('day') === $day)>{{ $day }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-9">
            <label class="field-label">Nama Siswa</label>
            @include('duties._student_picker')
        </div>
    </div>
    <div class="grid gap-4 md:grid-cols-12">
        <div class="md:col-span-4">
            <label class="field-label">Status Pelaksanaan</label>
            <select name="execution_status" class="field">
                <option value="" @selected(old('execution_status') === null)>Belum Diisi</option>
                @foreach (\App\Models\DutyExecution::STATUSES as $status)
                    <option value="{{ $status }}" @selected(old('execution_status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
            <p class="field-hint">Status langsung tercatat untuk tanggal pada hari yang dipilih.</p>
        </div>
    </div>
    <div>
        <label class="field-label">Tugas Piket</label>
        <select name="duty_task" required class="field">
            <option value="" @selected(old('duty_task') === null)>Pilih tugas piket</option>
            @foreach (\App\Models\DutySchedule::TASKS as $task)
                <option value="{{ $task }}" @selected(old('duty_task') === $task)>{{ $task }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex justify-end">
        <button class="btn btn-primary">
            <i data-lucide="plus" class="h-4 w-4"></i>
            Tambah Siswa
        </button>
    </div>
</form>

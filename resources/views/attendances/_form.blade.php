<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label class="field-label">Tanggal Kehadiran</label>
        <input type="date" name="attendance_date" value="{{ old('attendance_date', $attendance->attendance_date->format('Y-m-d')) }}" required class="field">
    </div>
    <div>
        <label class="field-label">Kategori Kehadiran</label>
        <select name="category" required class="field">
            @foreach (\App\Models\StudentAttendance::CATEGORIES as $category)
                <option value="{{ $category }}" @selected(old('category', $attendance->category) === $category)>{{ $category }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="mt-5">
    <label class="field-label">Keterangan (opsional)</label>
    <textarea name="notes" rows="3" placeholder="Informasi tambahan untuk kehadiran siswa ini..." class="field">{{ old('notes', $attendance->notes) }}</textarea>
</div>

<div class="mt-6 flex justify-end gap-3 border-t border-line pt-5">
    <a href="{{ route('attendances.index', ['att_date' => $attendance->attendance_date->format('Y-m-d')]) }}" class="btn btn-secondary">Batal</a>
    <button class="btn btn-primary">
        {{ $buttonText }}
    </button>
</div>

@php
    $selectedLevel = old('class_level', $student->class_level ?? '');
    $selectedMajor = old('major', $student->major ?? '');
    $selectedRombel = old('rombel', $student->rombel ?? '');
    $rombelPerClass = 6;
    $rombelReady = $selectedLevel !== '' && $selectedMajor !== '';
@endphp

@csrf
<div class="grid gap-5 md:grid-cols-2">
    <div>
        <label class="field-label">NIS</label>
        <input name="nis" value="{{ old('nis', $student->nis ?? '') }}" required class="field">
    </div>
    <div>
        <label class="field-label">Nama Lengkap</label>
        <input name="full_name" value="{{ old('full_name', $student->full_name ?? '') }}" required class="field">
    </div>
    <div>
        <label class="field-label">Kelas</label>
        <select id="class_level" name="class_level" required class="field">
            <option value="" disabled @selected($selectedLevel === '')>Pilih kelas</option>
            @foreach (['X', 'XI', 'XII'] as $level)
                <option value="{{ $level }}" @selected($selectedLevel === $level)>{{ $level }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="field-label">Jurusan</label>
        <select id="major" name="major" required class="field">
            <option value="" disabled @selected($selectedMajor === '')>Pilih jurusan</option>
            @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
                <option value="{{ $major }}" @selected($selectedMajor === $major)>{{ $major }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="field-label">Rombel</label>
        <select id="rombel" name="rombel" required @disabled(! $rombelReady) data-rombel-per-class="{{ $rombelPerClass }}" class="field">
            <option value="">Pilih kelas dan jurusan terlebih dahulu</option>
            @if ($rombelReady)
                @for ($i = 1; $i <= $rombelPerClass; $i++)
                    @php $option = $selectedMajor.' '.$selectedLevel.'-'.$i; @endphp
                    <option value="{{ $option }}" @selected($selectedRombel === $option)>{{ $option }}</option>
                @endfor
            @endif
        </select>
        <p class="field-hint">Pilihan rombel otomatis mengikuti kelas dan jurusan.</p>
    </div>
    <div>
        <label class="field-label">Nomor Telepon (opsional)</label>
        <input name="phone" value="{{ old('phone', $student->phone ?? '') }}" placeholder="Boleh dikosongkan" class="field">
    </div>
</div>
<div class="mt-7 border-t border-line pt-5">
    <h3 class="card-title">Akun Login Siswa (opsional)</h3>
    <p class="field-hint mt-1">Isi email dan password untuk membuatkan akun login siswa ini.</p>
    <div class="mt-4 grid gap-5 md:grid-cols-2">
        <div>
            <label class="field-label">Email Akun</label>
            <input type="email" name="account_email" value="{{ old('account_email', $student->user?->email ?? '') }}" placeholder="email@siswa.com" class="field" @disabled(isset($student) && $student->user)">
        </div>
        @unless (isset($student) && $student->user)
            <div>
                <label class="field-label">Password Akun</label>
                <input type="password" name="account_password" class="field" placeholder="Minimal 8 karakter">
            </div>
        @endunless
    </div>
</div>
<div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
    <a href="{{ route('students.index') }}" class="btn btn-secondary">Batal</a>
    <button class="btn btn-primary">{{ $buttonText }}</button>
</div>

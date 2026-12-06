@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl">
    <p class="eyebrow">Jadwal Pelajaran</p>
    <h1 class="page-title mt-1">Edit Jadwal Pelajaran</h1>
    <p class="page-subtitle">Perbarui judul, rombel, atau file jadwal.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('schedules.update', $schedule) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div class="space-y-5">
                <div>
                    <label class="field-label">Judul</label>
                    <input name="title" value="{{ old('title', $schedule->title) }}" required class="field">
                </div>
                <div>
                    <label class="field-label">Rombel</label>
                    <input name="rombel" value="{{ old('rombel', $schedule->rombel) }}" required class="field">
                </div>
                <div>
                    <label class="field-label">Ganti File (opsional)</label>
                    <input id="scheduleFile" data-upload-input type="file" name="file" accept=".xlsx,.xls,.csv,.ods,.pdf,.doc,.docx" class="field-file">
                    <button type="button" class="btn btn-secondary btn-sm mt-2 hidden" data-cancel-upload="scheduleFile">Batal</button>
                    @if ($schedule->file_name)
                        <p class="field-hint">
                            File saat ini: {{ $schedule->file_name }}
                            <a href="{{ route('schedules.download', $schedule) }}" class="link-primary ml-1">Unduh</a>
                        </p>
                    @endif
                    <p class="field-hint">Kosongkan jika tidak ingin mengganti file.</p>
                </div>
            </div>
            <div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
                <a href="{{ route('schedules.index') }}" class="btn btn-secondary">Batal</a>
                <button class="btn btn-primary">Perbarui</button>
            </div>
        </form>
    </div>
</div>
@endsection

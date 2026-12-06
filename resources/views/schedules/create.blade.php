@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl">
    <p class="eyebrow">Jadwal Pelajaran</p>
    <h1 class="page-title mt-1">Upload Jadwal Pelajaran</h1>
    <p class="page-subtitle">Tambahkan file jadwal pelajaran baru.</p>

    <form method="POST" action="{{ route('schedules.store') }}" enctype="multipart/form-data" class="panel panel-pad mt-6">
        @csrf
        <div class="space-y-5">
            <div>
                <label class="field-label">Judul</label>
                <input name="title" value="{{ old('title') }}" required class="field" placeholder="Contoh: Jadwal Pelajaran Kelas XI-2">
            </div>
            <div>
                <label class="field-label">Rombel</label>
                <input name="rombel" value="{{ old('rombel') }}" required class="field" placeholder="Contoh: XI-2">
            </div>
            <div>
                <label class="field-label">File jadwal dari Google Sheets (XLSX, XLS, CSV, ODS, PDF, DOC, DOCX)</label>
                <input id="scheduleFile" data-upload-input type="file" name="file" accept=".xlsx,.xls,.csv,.ods,.pdf,.doc,.docx" required class="field-file">
                <button type="button" class="btn btn-secondary btn-sm mt-2 hidden" data-cancel-upload="scheduleFile">Batal</button>
            </div>
        </div>
        <div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
            <a href="{{ route('schedules.index') }}" class="btn btn-secondary">Batal</a>
            <button class="btn btn-primary">Upload</button>
        </div>
    </form>
</div>
@endsection

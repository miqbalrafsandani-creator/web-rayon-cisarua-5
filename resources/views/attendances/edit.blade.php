@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <p class="eyebrow">Kehadiran Siswa</p>
    <h1 class="page-title mt-1">Edit Kehadiran Siswa</h1>
    <p class="page-subtitle">Perbarui tanggal, kategori, atau keterangan kehadiran berikut.</p>

    <div class="panel panel-pad mt-6">
        <div class="flex flex-wrap items-center gap-3 border-b border-line pb-4">
            <span class="font-semibold text-ink">{{ $attendance->student?->full_name ?? '-' }}</span>
            <span class="text-sm text-muted">
                NIS: {{ $attendance->student?->nis ?? '-' }} &bull;
                Kelas {{ $attendance->student?->class_level ?? '-' }} {{ $attendance->student?->major ?? '' }} &bull;
                {{ $attendance->student?->rombel ?? '-' }}
            </span>
        </div>

        <form method="POST" action="{{ route('attendances.update', $attendance) }}" class="mt-5">
            @csrf
            @method('PUT')
            @include('attendances._form', ['buttonText' => 'Simpan Kehadiran'])
        </form>
    </div>
</div>
@endsection

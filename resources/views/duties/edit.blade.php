@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl">
    <p class="eyebrow">Piket {{ ucfirst($duty->type) }}</p>
    <h1 class="page-title mt-1">
        {{ $duty->file_path ? 'Edit Jadwal Piket ' . ucfirst($duty->type) : 'Edit Data Siswa Piket ' . ucfirst($duty->type) }}
    </h1>
    <p class="page-subtitle">Perbarui data piket berikut.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('duties.update', $duty) }}">
            @csrf
            @method('PUT')
            @if ($duty->file_path)
                @include('duties._form', ['buttonText' => 'Perbarui'])
            @else
                @include('duties._student_edit_form', ['buttonText' => 'Perbarui Data Selengkapnya'])
            @endif
        </form>
    </div>
</div>
@endsection

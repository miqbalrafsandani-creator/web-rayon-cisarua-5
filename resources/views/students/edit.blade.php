@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <p class="eyebrow">Data Siswa</p>
    <h1 class="page-title mt-1">Edit Data Siswa</h1>
    <p class="page-subtitle">Perbarui data siswa berikut.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('students.update', $student) }}">
            @method('PUT')
            @include('students._form', ['buttonText' => 'Perbarui Data'])
        </form>
    </div>
</div>
@endsection

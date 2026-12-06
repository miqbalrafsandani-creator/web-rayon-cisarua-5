@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <p class="eyebrow">Data Siswa</p>
    <h1 class="page-title mt-1">Tambah Siswa</h1>
    <p class="page-subtitle">Lengkapi data siswa berikut, lalu simpan untuk menambahkan ke sistem.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('students.store') }}">
            @include('students._form', ['buttonText' => 'Simpan Data'])
        </form>
    </div>
</div>
@endsection

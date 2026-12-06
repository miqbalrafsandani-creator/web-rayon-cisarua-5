@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl">
    <p class="eyebrow">Piket</p>
    <h1 class="page-title mt-1">Tambah Jadwal Piket</h1>
    <p class="page-subtitle">Isi jadwal piket manual berikut.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('duties.store') }}">
            @csrf
            @include('duties._form', ['buttonText' => 'Simpan'])
        </form>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl">
    <p class="eyebrow">Kegiatan</p>
    <h1 class="page-title mt-1">Tambah Event</h1>
    <p class="page-subtitle">Buat pengumuman atau kegiatan rayon baru.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('events.store') }}" enctype="multipart/form-data">
            @csrf
            @include('events._form', ['buttonText' => 'Simpan'])
        </form>
    </div>
</div>
@endsection

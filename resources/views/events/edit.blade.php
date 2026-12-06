@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl">
    <p class="eyebrow">Kegiatan</p>
    <h1 class="page-title mt-1">Edit Event</h1>
    <p class="page-subtitle">Perbarui informasi event berikut.</p>

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('events.update', $event) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('events._form', ['buttonText' => 'Simpan'])
        </form>
    </div>
</div>
@endsection

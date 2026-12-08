@extends('layouts.app')

@section('content')
<a href="{{ route('users.index') }}" class="link-primary inline-flex items-center gap-1.5">
    <i data-lucide="arrow-left" class="h-4 w-4"></i>
    Kembali ke daftar kelompok
</a>

<div class="mt-4">
    <p class="eyebrow">Pengelolaan Akun</p>
    <h1 class="page-title mt-1">{{ $rayonGroup->name }}</h1>
    <p class="page-subtitle">{{ $rayons->count() }} rayon pada kelompok ini. Pilih rayon untuk melihat akunnya.</p>
</div>

<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($rayons as $rayon)
        @include('users._rayon-card', ['rayon' => $rayon])
    @empty
        <div class="panel sm:col-span-2 lg:col-span-3">
            <div class="empty-block">
                <i data-lucide="map" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i>
                <span>Belum ada rayon pada kelompok ini.</span>
            </div>
        </div>
    @endforelse
</div>
@endsection

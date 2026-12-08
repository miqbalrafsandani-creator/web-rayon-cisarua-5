@extends('layouts.app')

@section('content')
<div>
    <p class="eyebrow">Pengelolaan Platform</p>
    <h1 class="page-title mt-1">Daftar Rayon</h1>
    <p class="page-subtitle">Kelola rayon dalam platform RAYONKU.</p>
</div>

<form method="POST" action="{{ route('rayons.store') }}" class="panel panel-pad mt-6">
    @csrf
    <h2 class="card-title">Tambah Rayon</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <div>
            <label class="field-label" for="name">Nama Rayon</label>
            <input id="name" name="name" value="{{ old('name') }}" required class="field" placeholder="Nama rayon">
            @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="code">Kode Rayon</label>
            <input id="code" name="code" value="{{ old('code') }}" required class="field" placeholder="contoh: cisarua-6">
            @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="rayon_group_id">Kelompok Rayon <span class="text-muted">(opsional)</span></label>
            <select id="rayon_group_id" name="rayon_group_id" class="field">
                <option value="">Tanpa kelompok</option>
                @foreach ($rayonGroupOptions as $option)
                    <option value="{{ $option->id }}" @selected((string) old('rayon_group_id') === (string) $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
            @error('rayon_group_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="md:col-span-2">
            <label class="field-label" for="description">Keterangan</label>
            <textarea id="description" name="description" rows="2" class="field" placeholder="Keterangan rayon (opsional)">{{ old('description') }}</textarea>
            @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
    </div>
    <label class="mt-4 flex items-center gap-2 text-sm text-ink-soft">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-line accent-brand-700" @checked(old('is_active', '1'))>
        Rayon aktif
    </label>
    <div class="mt-5">
        <button type="submit" class="btn btn-primary">Tambah Rayon</button>
    </div>
</form>

@foreach ($groups as $group)
    <section class="mt-5 overflow-hidden rounded-xl border border-line bg-white shadow-panel">
        <details class="rayon-group">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-3.5 focus-visible:ring-2 focus-visible:ring-brand-600/30 focus-visible:outline-none [&::-webkit-details-marker]:hidden">
                <span class="flex flex-wrap items-baseline gap-x-2">
                    <span class="text-base font-bold tracking-tight text-ink">{{ $group->name }}</span>
                    <span class="text-sm text-muted">{{ $group->rayons->count() }} rayon</span>
                </span>
                <i data-lucide="chevron-down" class="rayon-chevron h-5 w-5 shrink-0 text-brand-700 transition-transform duration-300"></i>
            </summary>
            <ul class="divide-y divide-line border-t border-line px-5">
                @forelse ($group->rayons as $rayon)
                    @include('rayons._rayon-row')
                @empty
                    <li class="py-3 text-sm text-muted">Belum ada rayon pada kelompok ini.</li>
                @endforelse
            </ul>
        </details>
    </section>
@endforeach

@if ($ungroupedRayons->isNotEmpty())
    <section class="mt-5 overflow-hidden rounded-xl border border-line bg-white shadow-panel">
        <details class="rayon-group">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-3.5 focus-visible:ring-2 focus-visible:ring-brand-600/30 focus-visible:outline-none [&::-webkit-details-marker]:hidden">
                <span class="flex flex-wrap items-baseline gap-x-2">
                    <span class="text-base font-bold tracking-tight text-ink">Rayon Lainnya</span>
                    <span class="text-sm text-muted">{{ $ungroupedRayons->count() }} rayon</span>
                </span>
                <i data-lucide="chevron-down" class="rayon-chevron h-5 w-5 shrink-0 text-brand-700 transition-transform duration-300"></i>
            </summary>
            <ul class="divide-y divide-line border-t border-line px-5">
                @foreach ($ungroupedRayons as $rayon)
                    @include('rayons._rayon-row')
                @endforeach
            </ul>
        </details>
    </section>
@endif

@if ($groups->isEmpty() && $ungroupedRayons->isEmpty())
    <div class="panel mt-5">
        <div class="empty-block">
            <span>Belum ada data rayon.</span>
        </div>
    </div>
@endif
@endsection

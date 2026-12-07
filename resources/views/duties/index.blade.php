@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Kebersihan Rayon</p>
        <h1 class="page-title mt-1">Jadwal Piket</h1>
        <p class="page-subtitle">Semua jadwal piket rayon dan toilet.</p>
    </div>
    @if (auth()->user()->isAdmin())
        <a href="{{ route('duties.create') }}" class="btn btn-primary">
            <i data-lucide="plus" class="h-4 w-4"></i>
            Tambah Piket
        </a>
    @endif
</div>

<form method="GET" action="{{ route('duties.index') }}" class="panel mt-6 grid gap-3 p-4 sm:grid-cols-3">
    <select name="type" class="field">
        <option value="">Semua jenis</option>
        @foreach (['rayon', 'toilet'] as $type)
            <option value="{{ $type }}" @selected(request('type') === $type)>{{ ucfirst($type) }}</option>
        @endforeach
    </select>
    <select name="day" class="field">
        <option value="">Semua hari</option>
        @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $day)
            <option value="{{ $day }}" @selected(request('day') === $day)>{{ $day }}</option>
        @endforeach
    </select>
    <button type="submit" class="btn btn-ink">Filter</button>
</form>

<div class="mt-5 grid gap-4 md:grid-cols-2">
    @forelse ($duties as $duty)
        <article class="panel panel-pad border-t-4 {{ $duty->type === 'toilet' ? 'border-t-cyan-500' : 'border-t-brand-600' }}">
            <div class="flex items-start justify-between gap-3">
                <h2 class="card-title capitalize">Piket {{ $duty->type }}</h2>
                <span class="badge badge-neutral shrink-0">{{ $duty->day }}</span>
            </div>
            <p class="mt-1 text-[13px] text-muted">{{ $duty->rombel }}</p>
            <p class="mt-3 text-sm whitespace-pre-line text-ink">{{ $duty->members }}</p>
            @if ($duty->notes)
                <p class="mt-2 text-[13px] text-muted">{{ $duty->notes }}</p>
            @endif
            <div class="mt-4 flex items-center gap-4 border-t border-line pt-4 text-sm font-medium">
                @if ($duty->file_path)
                    <a class="link-primary inline-flex items-center gap-1.5" href="{{ route('duties.download', $duty) }}">
                        <i data-lucide="download" class="h-4 w-4"></i>
                        Unduh file
                    </a>
                    <span class="text-[13px] text-muted">{{ $duty->downloads_count ?? 0 }} unduhan</span>
                @endif
                @if (auth()->user()->isAdmin())
                    <span class="ml-auto flex items-center gap-4">
                        <a class="link-action" href="{{ route('duties.edit', $duty) }}">Edit</a>
                        <form class="inline" method="POST" action="{{ route('duties.destroy', $duty) }}">
                            @csrf
                            @method('DELETE')
                            <button class="link-danger">Hapus</button>
                        </form>
                    </span>
                @endif
            </div>
        </article>
    @empty
        <div class="panel md:col-span-2">
            <div class="empty-block">
                <i data-lucide="calendar-days" class="h-6 w-6 text-brand-600"></i>
                <span>Belum ada jadwal piket.</span>
            </div>
        </div>
    @endforelse
</div>

@if ($duties->hasPages())
    <div class="pagination-wrap mt-5">{{ $duties->links() }}</div>
@endif
@endsection

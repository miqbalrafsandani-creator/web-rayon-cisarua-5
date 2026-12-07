@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Kegiatan</p>
        <h1 class="page-title mt-1">Informasi</h1>
        <p class="page-subtitle">Pengumuman dan kegiatan {{ app(\App\Support\CurrentRayon::class)->get()?->name ?? 'rayon aktif' }}.</p>
    </div>
    @if (auth()->user()->isAdmin())
        <a href="{{ route('events.create') }}" class="btn btn-primary">
            <i data-lucide="plus" class="h-4 w-4"></i>
            Tambah Event
        </a>
    @endif
</div>

<div class="mt-6 space-y-4">
    @forelse ($events as $event)
        <article class="panel flex flex-col justify-between gap-5 p-4 sm:flex-row sm:items-start sm:p-5">
            <div class="flex min-w-0 flex-col gap-5 sm:flex-row">
                <a href="{{ route('events.show', $event) }}" class="flex h-28 w-full shrink-0 items-center justify-center overflow-hidden rounded-lg bg-amber-50 text-xs font-medium text-amber-700 ring-1 ring-amber-600/15 ring-inset sm:w-44">
                    @if ($event->banner_path)
                        <img src="{{ route('events.banner', $event) }}" alt="{{ $event->title }}" class="h-full w-full object-cover">
                    @else
                        <span class="flex flex-col items-center gap-1.5 text-muted">
                            <i data-lucide="image" class="h-6 w-6"></i>
                            Foto Event
                        </span>
                    @endif
                </a>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('events.show', $event) }}" class="text-[17px] font-semibold tracking-tight text-ink transition hover:text-brand-700">
                            {{ $event->title }}
                        </a>
                        @if (! $event->is_published)
                            <span class="badge badge-amber">Draft</span>
                        @endif
                    </div>
                    <p class="mt-1.5 flex flex-wrap items-center gap-x-2 text-[13px] text-muted">
                        <i data-lucide="calendar" class="h-3.5 w-3.5"></i>
                        {{ $event->starts_at->locale('id')->translatedFormat('d M Y') }} &bull; {{ $event->starts_at->format('H.i') }}
                        @if ($event->location)
                            <span class="inline-flex items-center gap-1">
                                <i data-lucide="map-pin" class="h-3.5 w-3.5"></i>
                                {{ $event->location }}
                            </span>
                        @endif
                    </p>
                    <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-ink-soft">{{ Str::limit($event->description, 180) }}</p>

                    @if ($event->attachment_path)
                        <a href="{{ route('events.attachment', $event) }}" class="badge badge-brand mt-3 transition hover:bg-brand-100">
                            <i data-lucide="paperclip" class="h-3.5 w-3.5"></i>
                            {{ $event->attachment_name ?? 'Lampiran File' }}
                        </a>
                    @endif
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-4 text-sm font-medium sm:pt-1">
                <a class="link-action" href="{{ route('events.show', $event) }}">Detail</a>
                @if (auth()->user()->isAdmin())
                    <a class="link-primary" href="{{ route('events.edit', $event) }}">Edit</a>
                    <form class="inline" method="POST" action="{{ route('events.destroy', $event) }}" onsubmit="return confirm('Hapus event ini?')">
                        @csrf
                        @method('DELETE')
                        <button class="link-danger">Hapus</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <div class="panel panel-pad text-center text-sm text-muted">
            <i data-lucide="megaphone" class="mx-auto mb-2 block h-6 w-6 text-rose-500"></i><span>Belum ada event yang dipublikasikan.</span>
        </div>
    @endforelse
</div>

@if ($events->hasPages())
    <div class="pagination-wrap mt-5">{{ $events->links() }}</div>
@endif
@endsection

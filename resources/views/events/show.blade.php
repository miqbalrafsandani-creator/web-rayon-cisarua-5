@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('events.index') }}" class="link-primary inline-flex items-center gap-1.5">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali ke Event
        </a>
        @if (auth()->user()->isAdmin())
            <div class="flex items-center gap-2">
                <a href="{{ route('events.edit', $event) }}" class="btn btn-secondary btn-sm">Edit</a>
                <form method="POST" action="{{ route('events.destroy', $event) }}" onsubmit="return confirm('Hapus event ini?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger-soft btn-sm">Hapus</button>
                </form>
            </div>
        @endif
    </div>

    <article class="panel mt-5 overflow-hidden">
        @if ($event->banner_path)
            <img src="{{ route('events.banner', $event) }}" alt="{{ $event->title }}" class="max-h-96 w-full object-cover">
        @endif
        <div class="p-6 sm:p-8">
            <p class="eyebrow">
                {{ $event->starts_at->locale('id')->translatedFormat('d F Y, H.i') }}
                @if ($event->location)
                    &bull; {{ $event->location }}
                @endif
            </p>
            <h1 class="mt-2 text-[26px] leading-tight font-semibold tracking-tight text-ink">{{ $event->title }}</h1>
            <p class="mt-5 leading-7 whitespace-pre-line text-ink-soft">{{ $event->description }}</p>

            @if ($event->attachment_path)
                <div class="mt-6 border-t border-line pt-5">
                    <a href="{{ route('events.attachment', $event) }}" class="btn btn-secondary">
                        <i data-lucide="download" class="h-4 w-4"></i>
                        Unduh Lampiran: {{ $event->attachment_name ?? 'File Lampiran' }}
                    </a>
                </div>
            @endif
        </div>
    </article>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="eyebrow">{{ $isGlobalDashboard ? 'Ringkasan Global' : 'Ringkasan Rayon' }}</p>
        <h1 class="page-title mt-1">Dashboard</h1>
        <p class="page-subtitle">Halo, {{ auth()->user()->name }}. {{ $personalStudent ? 'Berikut ringkasan rayon dan jadwal piketmu hari ini.' : 'Berikut gambaran '.($isGlobalDashboard ? 'seluruh rayon' : 'rayon').' hari ini.' }}</p>
    </div>
    <div class="flex flex-col items-start gap-2 sm:items-end">
        @php $activeRayon = app(\App\Support\CurrentRayon::class)->get(); @endphp
        @if ($activeRayon)
            <p class="badge badge-brand" title="{{ $activeRayon->name }}">
                <i data-lucide="map-pin" class="h-3.5 w-3.5 shrink-0"></i>
                {{ $isGlobalDashboard ? 'Konteks aktif: '.$activeRayon->name : $activeRayon->name }}
            </p>
        @endif
        <p class="flex items-center gap-2 text-sm text-muted">
            <i data-lucide="calendar" class="h-4 w-4"></i>
            {{ now()->locale('id')->translatedFormat('l, d F Y') }}
        </p>
    </div>
</div>

<section class="panel mt-6 overflow-hidden">
    <div class="grid gap-px bg-line sm:grid-cols-2 lg:grid-cols-4">
        <div class="border-t-4 border-t-brand-600 bg-white p-5 sm:p-6">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Total Siswa</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-600/15 ring-inset">
                    <i data-lucide="users" class="h-[18px] w-[18px]"></i>
                </span>
            </div>
            <p class="mt-2 text-[34px] leading-none font-semibold tracking-tight text-brand-800">{{ $totalStudents }}</p>
            <p class="mt-2 text-[13px] text-muted">siswa terdaftar di {{ $isGlobalDashboard ? 'seluruh rayon' : 'rayon' }}</p>
        </div>
        @php
            $classStats = [
                ['level' => 'X', 'border' => 'border-t-sky-500', 'chip' => 'bg-sky-50 text-sky-700 ring-sky-600/15', 'icon' => 'graduation-cap'],
                ['level' => 'XI', 'border' => 'border-t-violet-500', 'chip' => 'bg-violet-50 text-violet-700 ring-violet-600/15', 'icon' => 'book-open'],
                ['level' => 'XII', 'border' => 'border-t-amber-500', 'chip' => 'bg-amber-50 text-amber-700 ring-amber-600/15', 'icon' => 'award'],
            ];
            $executionBadges = [
                'Sudah Piket' => 'badge-emerald',
                'Belum Piket' => 'badge-amber',
                'Izin' => 'badge-sky',
            ];
            $attendanceCards = [
                ['label' => 'Hadir', 'border' => 'border-t-emerald-500', 'icon' => 'user-check'],
                ['label' => 'Izin', 'border' => 'border-t-sky-500', 'icon' => 'mail'],
                ['label' => 'Sakit', 'border' => 'border-t-rose-500', 'icon' => 'thermometer'],
                ['label' => 'PKL', 'border' => 'border-t-violet-500', 'icon' => 'briefcase'],
                ['label' => 'Dispensasi', 'border' => 'border-t-amber-500', 'icon' => 'clock'],
                ['label' => 'Alfa', 'border' => 'border-t-red-800', 'icon' => 'user-x'],
                ['label' => 'Belum Diisi', 'border' => 'border-t-stone-400', 'icon' => 'clipboard-list'],
            ];
        @endphp
        @foreach ($classStats as $stat)
            <div class="border-t-4 {{ $stat['border'] }} bg-white p-5 sm:p-6">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Kelas {{ $stat['level'] }}</p>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg ring-1 ring-inset {{ $stat['chip'] }}">
                        <i data-lucide="{{ $stat['icon'] }}" class="h-[18px] w-[18px]"></i>
                    </span>
                </div>
                <p class="mt-2 text-[34px] leading-none font-semibold tracking-tight text-ink">{{ $classDistribution[$stat['level']] ?? 0 }}</p>
                <p class="mt-2 text-[13px] text-muted">siswa kelas {{ $stat['level'] }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="panel panel-pad mt-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <h2 class="card-title">Kehadiran Hari Ini</h2>
            <p class="card-subtitle">{{ $isGlobalDashboard ? 'Seluruh rayon • ' : '' }}Ringkasan untuk {{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
        </div>
        <a href="{{ route('attendances.index') }}" class="link-primary shrink-0">Buka Kehadiran</a>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
        @foreach ($attendanceCards as $card)
            <div class="rounded-xl border border-line border-t-4 {{ $card['border'] }} bg-paper p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">{{ $card['label'] }}</p>
                    <i data-lucide="{{ $card['icon'] }}" class="h-4 w-4 shrink-0 text-muted"></i>
                </div>
                <p class="mt-2 text-[26px] leading-none font-semibold tracking-tight text-ink">{{ $attendanceToday[$card['label']] ?? 0 }}</p>
            </div>
        @endforeach
    </div>
</section>

@if ($personalStudent)
    <section class="panel panel-pad mt-5">
        <h2 class="card-title">Piket Saya Hari Ini</h2>
        <p class="card-subtitle">Jadwal piket saya untuk hari ini.</p>
        <div class="mt-3 divide-y divide-line/70">
            @forelse ($personalDuties as $duty)
                @php $status = $duty->executions->first()?->status ?? 'Belum Piket'; @endphp
                <div class="flex items-center gap-3 py-3 text-sm">
                    <span class="badge {{ $duty->type === 'toilet' ? 'badge-cyan' : 'badge-brand' }} shrink-0">Piket {{ ucfirst($duty->type) }}</span>
                    <span class="badge {{ $executionBadges[$status] ?? 'badge-neutral' }}">{{ $status }}</span>
                </div>
            @empty
                <p class="py-4 text-sm text-muted">Tidak ada jadwal piket saya hari ini.</p>
            @endforelse
        </div>
    </section>
@endif

<div class="mt-5 grid gap-5 lg:grid-cols-5">
    <section class="panel panel-pad lg:col-span-3">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="card-title">Piket Hari Ini</h2>
                <p class="card-subtitle">Jadwal piket yang sedang berjalan</p>
            </div>
            <a href="{{ route('duties.rayon') }}" class="link-primary shrink-0">Piket Rayon</a>
        </div>
        <div class="mt-3 divide-y divide-line/70">
            @forelse ($todayDuties as $duty)
                <div class="flex items-center gap-4 py-3.5 text-sm">
                    <span class="badge {{ $duty->type === 'toilet' ? 'badge-cyan' : 'badge-brand' }} shrink-0">
                        <i data-lucide="{{ $duty->type === 'toilet' ? 'droplets' : 'building-2' }}" class="h-3.5 w-3.5"></i>
                        Piket {{ ucfirst($duty->type) }}
                    </span>
                    <span class="min-w-0 flex-1 text-right">
                        <span class="block truncate font-medium text-ink">{{ $duty->members }}</span>
                        <span class="block text-xs text-muted">{{ $duty->rombel }}</span>
                        @if ($duty->student_id)
                            @php $status = $duty->executions->first()?->status ?? 'Belum Piket'; @endphp
                            <span class="badge {{ $executionBadges[$status] ?? 'badge-neutral' }} mt-1">{{ $status }}</span>
                        @endif
                    </span>
                </div>
            @empty
                <div class="flex items-center gap-3 py-5 text-sm text-muted">
                    <i data-lucide="sparkles" class="h-5 w-5 shrink-0 text-brand-600"></i>
                    Belum ada jadwal piket untuk hari ini.
                </div>
            @endforelse
            @if ($todayPiketBelum->isNotEmpty())
                <div class="border-t border-line pt-3">
                    <p class="text-[13px] font-medium text-ink">Belum piket hari ini ({{ $todayPiketBelum->count() }}):</p>
                    <p class="mt-1 text-[13px] text-muted">{{ $todayPiketBelum->map(fn ($duty) => $duty->student?->full_name ?? $duty->members)->join(', ') }}</p>
                </div>
            @endif
        </div>
    </section>

    <section class="panel panel-pad lg:col-span-2">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="card-title">Event Terdekat</h2>
                <p class="card-subtitle">Kegiatan rayon mendatang</p>
            </div>
            <a href="{{ route('events.index') }}" class="link-primary shrink-0">Semua Event</a>
        </div>
        <div class="mt-3 divide-y divide-line/70">
            @forelse ($upcomingEvents as $event)
                <a href="{{ route('events.show', $event) }}" class="group flex items-center gap-3.5 py-3.5">
                    <span class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-lg bg-amber-50 text-amber-700 ring-1 ring-amber-600/20 ring-inset">
                        <span class="text-[15px] leading-none font-semibold">{{ $event->starts_at->format('d') }}</span>
                        <span class="mt-0.5 text-[10px] font-semibold tracking-wide uppercase">{{ $event->starts_at->locale('id')->translatedFormat('M') }}</span>
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-ink group-hover:text-brand-700">{{ $event->title }}</span>
                        <span class="mt-0.5 block text-xs text-muted">
                            {{ $event->starts_at->locale('id')->translatedFormat('l') }} &bull; {{ $event->starts_at->format('H.i') }}
                            @if ($event->location)
                                &bull; {{ $event->location }}
                            @endif
                        </span>
                    </span>
                </a>
            @empty
                <div class="flex items-center gap-3 py-5 text-sm text-muted">
                    <i data-lucide="megaphone" class="h-5 w-5 shrink-0 text-brand-600"></i>
                    Belum ada event terdekat.
                </div>
            @endforelse
        </div>
    </section>
</div>

<section class="panel panel-pad mt-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <h2 class="card-title">Distribusi Jurusan</h2>
            <p class="card-subtitle">Persebaran siswa berdasarkan jurusan</p>
        </div>
        <p class="text-[13px] text-muted">Total {{ $totalStudents }} siswa</p>
    </div>
    <div class="mt-5 grid gap-x-10 gap-y-4 md:grid-cols-2">
        @php
            $majorColors = [
                'PPLG' => 'bg-sky-500',
                'DKV' => 'bg-rose-500',
                'TJKT' => 'bg-teal-500',
                'HTL' => 'bg-amber-500',
                'PMN' => 'bg-emerald-500',
                'KLN' => 'bg-orange-500',
                'MPLB' => 'bg-violet-500',
            ];
        @endphp
        @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
            @php
                $count = $majorDistribution[$major] ?? 0;
                $percent = $totalStudents ? round(($count / $totalStudents) * 100) : 0;
            @endphp
            <div>
                <div class="mb-1.5 flex items-baseline justify-between text-sm">
                    <span class="font-medium text-ink">
                        <span class="mr-1.5 inline-block h-2.5 w-2.5 rounded-full {{ $majorColors[$major] }}"></span>{{ $major }}
                    </span>
                    <span class="text-muted">{{ $count }} siswa &bull; {{ $percent }}%</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-stone-200/70">
                    <div class="h-full rounded-full {{ $majorColors[$major] }}" style="width: {{ $percent }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endsection

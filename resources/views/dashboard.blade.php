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

{{-- Strip ringkasan tanpa kartu bersarang: total siswa sebagai angka utama,
     tiga tingkat di bawahnya sebagai angka pendukung, dipisahkan whitespace
     dan garis vertikal tipis. Satu keluarga warna brand untuk seluruhnya. --}}
<section class="mt-8" aria-label="Ringkasan siswa">
    <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-[1.35fr_1fr_1fr_1fr] lg:gap-y-0">
        <div>
            <p class="flex items-center gap-2 text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">
                <i data-lucide="users" class="h-4 w-4 text-brand-600"></i>
                Total Siswa
            </p>
            <p class="mt-2 text-[40px] leading-none font-semibold tracking-tight text-brand-800 tabular-nums">{{ $totalStudents }}</p>
            <p class="mt-2 text-[13px] text-muted">siswa terdaftar di {{ $isGlobalDashboard ? 'seluruh rayon' : 'rayon' }}</p>
            @php $totalForBar = $totalStudents ?: 1; @endphp
            <p class="mt-4 text-[11px] tracking-wide text-muted uppercase">Komposisi per tingkat</p>
            <div class="mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-brand-50" aria-hidden="true">
                <div class="bg-brand-700" style="width: {{ round(($classDistribution['X'] ?? 0) / $totalForBar * 100, 1) }}%"></div>
                <div class="bg-brand-400" style="width: {{ round(($classDistribution['XI'] ?? 0) / $totalForBar * 100, 1) }}%"></div>
                <div class="bg-brand-200" style="width: {{ round(($classDistribution['XII'] ?? 0) / $totalForBar * 100, 1) }}%"></div>
            </div>
        </div>
        @php
            $classStats = [
                ['level' => 'X'],
                ['level' => 'XI'],
                ['level' => 'XII'],
            ];
            $executionBadges = [
                'Sudah Piket' => 'badge-emerald',
                'Belum Piket' => 'badge-amber',
                'Izin' => 'badge-sky',
            ];
            $attendanceCards = [
                ['label' => 'Hadir', 'icon' => 'user-check'],
                ['label' => 'Izin', 'icon' => 'mail'],
                ['label' => 'Sakit', 'icon' => 'thermometer'],
                ['label' => 'PKL', 'icon' => 'briefcase'],
                ['label' => 'Dispensasi', 'icon' => 'clock'],
                ['label' => 'Alfa', 'icon' => 'user-x'],
                ['label' => 'Belum Diisi', 'icon' => 'clipboard-list'],
            ];
        @endphp
        @foreach ($classStats as $stat)
            @php
                $classCount = $classDistribution[$stat['level']] ?? 0;
                $classPercent = $totalStudents ? round($classCount / $totalStudents * 100) : 0;
            @endphp
            <div class="lg:border-l lg:border-line lg:pl-8">
                <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Kelas {{ $stat['level'] }}</p>
                <p class="mt-2 text-[30px] leading-none font-semibold tracking-tight text-ink tabular-nums">{{ $classCount }}</p>
                <p class="mt-2 text-[13px] text-muted">siswa &middot; {{ $classPercent }}% dari total</p>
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
    <div class="mt-5 grid grid-cols-2 gap-x-4 gap-y-5 border-t border-line pt-5 md:grid-cols-4 xl:grid-cols-7">
        @foreach ($attendanceCards as $card)
            <div>
                <p class="flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">
                    <i data-lucide="{{ $card['icon'] }}" class="h-3.5 w-3.5 shrink-0"></i>
                    {{ $card['label'] }}
                </p>
                <p class="mt-1.5 text-[26px] leading-none font-semibold tracking-tight text-ink tabular-nums">{{ $attendanceToday[$card['label']] ?? 0 }}</p>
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
            // Satu warna aksen untuk seluruh bar: panjang bar yang membawa makna,
            // bukan warna yang berbeda-beda per jurusan.
            $majorColors = [
                'PPLG' => 'bg-brand-600',
                'DKV' => 'bg-brand-600',
                'TJKT' => 'bg-brand-600',
                'HTL' => 'bg-brand-600',
                'PMN' => 'bg-brand-600',
                'KLN' => 'bg-brand-600',
                'MPLB' => 'bg-brand-600',
            ];
        @endphp
        @foreach (['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'] as $major)
            @php
                $count = $majorDistribution[$major] ?? 0;
                $percent = $totalStudents ? round(($count / $totalStudents) * 100) : 0;
            @endphp
            <div>
                <div class="mb-1.5 flex items-baseline justify-between text-sm">
                    <span class="font-medium text-ink">{{ $major }}</span>
                    <span class="text-muted">{{ $count }} siswa &bull; {{ $percent }}%</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-brand-50">
                    <div class="h-full rounded-full {{ $majorColors[$major] }}" style="width: {{ $percent }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endsection

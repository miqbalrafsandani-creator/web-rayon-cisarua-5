<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'RAYONKU — Satu Platform, Semua Informasi Rayon' }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rayonku.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <div class="flex min-h-screen flex-col md:flex-row">
        <aside class="flex w-full shrink-0 flex-col overflow-y-auto overscroll-contain border-b border-line bg-white md:sticky md:top-0 md:h-dvh md:w-[252px] md:border-r md:border-b-0">
            <div class="px-5 pt-5 pb-4 md:px-6 md:pt-6 md:pb-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <img src="{{ asset('images/logo-rayonku.png') }}" alt="RAYONKU" class="h-14 w-auto object-contain">
                    <span class="leading-tight">
                        <span class="block text-[16px] font-bold tracking-tight text-ink">RAYONKU</span>
                        <span class="block text-xs text-muted">Semua Informasi Rayon</span>
                    </span>
                </a>
                @php $activeRayon = app(\App\Support\CurrentRayon::class)->get(); @endphp
                @if (auth()->user()?->isGlobalOperator())
                    @php
                        $switchableGroups = \App\Models\RayonGroup::query()
                            ->whereHas('rayons', fn ($query) => $query->where('is_active', true))
                            ->with(['rayons' => function ($query) {
                                $query->where('is_active', true)->orderByRaw('LENGTH(name) ASC, name ASC');
                            }])
                            ->orderBy('name')
                            ->get(['id', 'name']);
                        $ungroupedRayons = \App\Models\Rayon::query()
                            ->where('is_active', true)
                            ->whereNull('rayon_group_id')
                            ->orderByRaw('LENGTH(name) ASC, name ASC')
                            ->get(['id', 'name']);
                    @endphp
                    @if ($switchableGroups->isNotEmpty() || $ungroupedRayons->isNotEmpty())
                        <form method="POST" action="{{ route('rayon.switch') }}" class="mt-3">
                            @csrf
                            <label for="active-rayon" class="field-label">Rayon Aktif</label>
                            <div class="flex gap-2">
                                <select id="active-rayon" name="rayon_id" class="field flex-1">
                                    @foreach ($switchableGroups as $switchableGroup)
                                        <optgroup label="{{ $switchableGroup->name }}">
                                            @foreach ($switchableGroup->rayons as $rayonOption)
                                                <option value="{{ $rayonOption->id }}" @selected($activeRayon?->id === $rayonOption->id)>{{ $rayonOption->name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                    @if ($ungroupedRayons->isNotEmpty())
                                        <optgroup label="Rayon Lainnya">
                                            @foreach ($ungroupedRayons as $rayonOption)
                                                <option value="{{ $rayonOption->id }}" @selected($activeRayon?->id === $rayonOption->id)>{{ $rayonOption->name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm shrink-0" title="Ganti rayon aktif">
                                    <i data-lucide="check" class="h-4 w-4"></i>
                                    <span class="sr-only">Ganti rayon aktif</span>
                                </button>
                            </div>
                        </form>
                    @endif
                @elseif ($activeRayon)
                    <p class="badge badge-brand mt-3 max-w-full" title="{{ $activeRayon->name }}">
                        <i data-lucide="map-pin" class="h-3.5 w-3.5 shrink-0"></i>
                        <span class="truncate">{{ $activeRayon->name }}</span>
                    </p>
                @endif
            </div>

            <nav class="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-col md:overflow-visible md:px-3 md:pb-2">
                @php
                    $currentDuty = request()->route('duty');
                    $dutyType = $currentDuty instanceof \App\Models\DutySchedule
                        ? $currentDuty->type
                        : request('type');

                    $navItems = [
                        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard') || request()->is('/')],
                        ['label' => 'Data Siswa', 'icon' => 'users', 'route' => 'students.index', 'active' => request()->routeIs('students.*')],
                        ['label' => 'Kehadiran Siswa', 'icon' => 'calendar-check', 'route' => 'attendances.index', 'active' => request()->routeIs('attendances.*')],
                        ['label' => 'Jadwal Pelajaran', 'icon' => 'calendar-days', 'route' => 'schedules.index', 'active' => request()->routeIs('schedules.*')],
                        ['label' => 'Piket Rayon', 'icon' => 'building-2', 'route' => 'duties.rayon', 'active' => request()->routeIs('duties.rayon') || (request()->routeIs('duties.*') && $dutyType !== 'toilet' && ! request()->routeIs('duties.toilet'))],
                        ['label' => 'Piket Toilet', 'icon' => 'droplets', 'route' => 'duties.toilet', 'active' => request()->routeIs('duties.toilet') || (request()->routeIs('duties.*') && $dutyType === 'toilet')],
                        ['label' => 'Informasi', 'icon' => 'megaphone', 'route' => 'events.index', 'active' => request()->routeIs('events.*')],
                    ];

                    if (auth()->user()?->isStudent()) {
                        $navItems[] = ['label' => 'Teman Rayon', 'icon' => 'users', 'route' => 'teman.index', 'active' => request()->routeIs('teman.*')];
                    }

                    if (auth()->user()?->isStudent() && (auth()->user()?->student || auth()->user()?->siswa)) {
                        $navItems[] = ['label' => 'Profil Saya', 'icon' => 'user-round', 'route' => 'profile.show', 'active' => request()->routeIs('profile.*')];
                    }

                    if (auth()->user()?->isSuperAdmin()) {
                        $navItems[] = ['label' => 'Kelola Rayon', 'icon' => 'map', 'route' => 'rayons.index', 'active' => request()->routeIs('rayons.*')];
                    }

                    if (auth()->user()?->canManageRayon()) {
                        $navItems[] = ['label' => 'Kelola Akun', 'icon' => 'users', 'route' => 'users.index', 'active' => request()->routeIs('users.*')];
                    }
                @endphp

                <p class="nav-section-label hidden md:block">Menu Utama</p>

                @foreach ($navItems as $item)
                    <a
                        href="{{ route($item['route']) }}"
                        class="nav-item {{ $item['active'] ? 'nav-item-active' : '' }}"
                        @if ($item['active']) aria-current="page" @endif
                    >
                        <i data-lucide="{{ $item['icon'] }}" class="h-[18px] w-[18px] shrink-0"></i>
                        <span>{{ $item['label'] }}</span>
                        @if ($item['active'])
                            <span class="ml-auto hidden h-1.5 w-1.5 rounded-full bg-brand-600 md:block"></span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="mt-auto flex items-center gap-1 border-t border-line px-3 py-3 md:flex-col md:items-stretch md:px-3 md:py-4">
                <div class="mr-auto flex min-w-0 items-center gap-2.5 md:mr-0 md:px-2 md:pb-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-semibold text-brand-700 ring-1 ring-brand-600/15 ring-inset">
                        {{ strtoupper(substr(auth()->user()->name ?? 'R', 0, 1)) }}
                    </span>
                    <span class="hidden min-w-0 leading-tight sm:block md:block">
                        <span class="block truncate text-sm font-semibold text-ink">{{ auth()->user()->name }}</span>
                        <span class="block text-xs text-muted">{{ match (auth()->user()->role) { 'super_admin' => 'Super Admin', 'central_admin' => 'Admin Pusat', 'admin' => 'Admin rayon', default => 'Siswa' } }}</span>
                    </span>
                </div>

                <p class="nav-section-label hidden md:block">Akun</p>

                <a
                    href="{{ route('password.edit') }}"
                    class="nav-item {{ request()->routeIs('password.*') ? 'nav-item-active' : '' }}"
                    @if (request()->routeIs('password.*')) aria-current="page" @endif
                >
                    <i data-lucide="key-round" class="h-[18px] w-[18px] shrink-0"></i>
                    <span>Ubah Password</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="md:w-full">
                    @csrf
                    <button type="submit" class="nav-item w-full hover:bg-red-50 hover:text-red-600">
                        <i data-lucide="log-out" class="h-[18px] w-[18px] shrink-0"></i>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        <main class="w-full min-w-0 flex-1 px-4 py-6 sm:px-6 md:px-10 md:py-9">
            <div class="mx-auto w-full max-w-[1180px]">
                @if (session('success'))
                    <div class="alert alert-success">
                        <i data-lucide="check" class="mt-0.5 h-[18px] w-[18px] shrink-0"></i>
                        <p class="font-medium">{{ session('success') }}</p>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-error">
                        <i data-lucide="circle-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0"></i>
                        <p class="font-medium">{{ session('error') }}</p>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-error">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0"></i>
                        <div>
                            <p class="font-semibold">Mohon periksa kembali isian berikut:</p>
                            <ul class="mt-1 list-inside list-disc space-y-0.5">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>

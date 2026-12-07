<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Web Rayon Cisarua 5' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <div class="flex min-h-screen flex-col md:flex-row">
        <aside class="flex w-full shrink-0 flex-col border-b border-line bg-white md:sticky md:top-0 md:h-screen md:w-[252px] md:border-r md:border-b-0">
            <div class="flex items-center justify-between px-5 pt-5 pb-4 md:px-6 md:pt-6 md:pb-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-brand-800 text-[17px] font-semibold tracking-tight text-white shadow-sm">R</span>
                    <span class="leading-tight">
                        <span class="block text-[15px] font-semibold tracking-tight text-ink">Rayon Cisarua 5</span>
                        <span class="block text-xs text-muted">Sistem Informasi Rayon</span>
                    </span>
                </a>
            </div>

            <nav class="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-col md:overflow-visible md:px-3 md:pb-2">
                @php
                    $currentDuty = request()->route('duty');
                    $dutyType = $currentDuty instanceof \App\Models\DutySchedule
                        ? $currentDuty->type
                        : request('type');

                    $navItems = [
                        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'iconClass' => 'text-sky-600', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard') || request()->is('/')],
                        ['label' => 'Data Siswa', 'icon' => 'users', 'iconClass' => 'text-violet-600', 'route' => 'students.index', 'active' => request()->routeIs('students.*')],
                        ['label' => 'Kehadiran Siswa', 'icon' => 'calendar-check', 'iconClass' => 'text-teal-600', 'route' => 'attendances.index', 'active' => request()->routeIs('attendances.*')],
                        ['label' => 'Jadwal Pelajaran', 'icon' => 'calendar-days', 'iconClass' => 'text-amber-600', 'route' => 'schedules.index', 'active' => request()->routeIs('schedules.*')],
                        ['label' => 'Piket Rayon', 'icon' => 'building-2', 'iconClass' => 'text-emerald-600', 'route' => 'duties.rayon', 'active' => request()->routeIs('duties.rayon') || (request()->routeIs('duties.*') && $dutyType !== 'toilet' && ! request()->routeIs('duties.toilet'))],
                        ['label' => 'Piket Toilet', 'icon' => 'droplets', 'iconClass' => 'text-cyan-600', 'route' => 'duties.toilet', 'active' => request()->routeIs('duties.toilet') || (request()->routeIs('duties.*') && $dutyType === 'toilet')],
                        ['label' => 'Informasi', 'icon' => 'megaphone', 'iconClass' => 'text-rose-600', 'route' => 'events.index', 'active' => request()->routeIs('events.*')],
                    ];

                    if (auth()->user()?->isSuperAdmin()) {
                        $navItems[] = ['label' => 'Kelola Rayon', 'icon' => 'map', 'iconClass' => 'text-brand-700', 'route' => 'rayons.index', 'active' => request()->routeIs('rayons.*')];
                        $navItems[] = ['label' => 'Kelola Akun', 'icon' => 'users', 'iconClass' => 'text-brand-700', 'route' => 'users.index', 'active' => request()->routeIs('users.*')];
                    }
                @endphp

                <p class="nav-section-label hidden md:block">Menu Utama</p>

                @foreach ($navItems as $item)
                    <a
                        href="{{ route($item['route']) }}"
                        class="nav-item {{ $item['active'] ? 'bg-[#F1F5F9] font-semibold text-ink' : '' }}"
                    >
                        <i data-lucide="{{ $item['icon'] }}" class="h-[18px] w-[18px] shrink-0 {{ $item['iconClass'] }}"></i>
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
                    class="nav-item {{ request()->routeIs('password.*') ? 'bg-[#F1F5F9] font-semibold text-ink' : '' }}"
                >
                    <i data-lucide="key-round" class="h-[18px] w-[18px] shrink-0 text-amber-600"></i>
                    <span>Ubah Password</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="md:w-full">
                    @csrf
                    <button type="submit" class="nav-item w-full hover:bg-red-50 hover:text-red-600">
                        <i data-lucide="log-out" class="h-[18px] w-[18px] shrink-0 text-muted"></i>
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

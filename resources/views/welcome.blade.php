<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="RAYONKU — Satu Platform, Semua Informasi Rayon SMK Wikrama Bogor.">
    <title>RAYONKU — Satu Platform, Semua Informasi Rayon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper font-sans text-ink antialiased">
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-5 py-4 sm:px-8">
            <a href="{{ route('landing') }}" class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-brand-800 text-[17px] font-bold tracking-tight text-white shadow-sm">R</span>
                <span class="leading-tight">
                    <span class="block text-[16px] font-bold tracking-tight text-ink">RAYONKU</span>
                    <span class="block text-xs text-muted">SMK Wikrama Bogor</span>
                </span>
            </a>
            <nav class="flex items-center gap-2 sm:gap-3" aria-label="Navigasi halaman">
                <a href="#fitur" class="link-action hidden sm:inline-block">Fitur</a>
                <a href="#cara-penggunaan" class="link-action hidden sm:inline-block">Cara Penggunaan</a>
                @auth
                    <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm sm:px-4 sm:py-2.5 sm:text-sm">
                        Dashboard
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-primary btn-sm sm:px-4 sm:py-2.5 sm:text-sm">
                        Login
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    <main>
        <section class="mx-auto w-full max-w-6xl px-5 pt-14 pb-16 sm:px-8 sm:pt-20 sm:pb-24">
            <p class="eyebrow">Satu platform untuk seluruh rayon</p>
            <h1 class="mt-4 max-w-3xl text-[36px] leading-[1.12] font-semibold tracking-tight text-ink sm:text-[48px]">
                Semua informasi rayon, dalam satu tempat.
            </h1>
            <p class="mt-5 max-w-2xl text-base leading-relaxed text-ink-soft sm:text-lg">
                RAYONKU membantu admin dan siswa mengelola data siswa, kehadiran, jadwal pelajaran,
                piket, serta informasi kegiatan untuk setiap rayon SMK Wikrama Bogor — terpusat,
                teratur, dan sesuai peran masing-masing pengguna.
            </p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn btn-primary px-5 py-3">
                        Buka Dashboard
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-primary px-5 py-3">
                        Login ke RAYONKU
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @endauth
                <a href="#fitur" class="btn btn-secondary px-5 py-3">Lihat Fitur</a>
            </div>
        </section>

        <section id="fitur" class="border-t border-line bg-white">
            <div class="mx-auto w-full max-w-6xl scroll-mt-8 px-5 py-14 sm:px-8 sm:py-16">
                <p class="eyebrow">Fitur utama</p>
                <h2 class="mt-3 text-[28px] font-semibold tracking-tight text-ink">Satu platform, semua kebutuhan rayon</h2>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted sm:text-[15px]">
                    Setiap rayon bekerja dengan data dan konteksnya sendiri, tetapi semua dikelola
                    melalui satu platform yang sama.
                </p>

                <div class="mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @php
                        $features = [
                            ['icon' => 'users', 'title' => 'Data Siswa', 'text' => 'Kelola data siswa per rayon, jurusan, dan rombel dalam satu tempat yang terpusat.'],
                            ['icon' => 'calendar-check', 'title' => 'Kehadiran Siswa', 'text' => 'Catat kehadiran harian dan pantau rekapnya untuk rayon aktif setiap hari.'],
                            ['icon' => 'calendar-days', 'title' => 'Jadwal Pelajaran', 'text' => 'Bagikan file jadwal pelajaran terbaru untuk siswa dan admin rayon.'],
                            ['icon' => 'building-2', 'title' => 'Piket Rayon & Toilet', 'text' => 'Jadwal piket, pelaksanaan, riwayat, dan rekapnya terpantau setiap hari.'],
                            ['icon' => 'megaphone', 'title' => 'Informasi & Event', 'text' => 'Publikasikan pengumuman, banner, dan lampiran kegiatan rayon.'],
                            ['icon' => 'shield-check', 'title' => 'Multi-Rayon yang Aman', 'text' => 'Super Admin dan Admin Pusat berpindah konteks rayon; data antar-rayon tetap terisolasi.'],
                        ];
                    @endphp
                    @foreach ($features as $feature)
                        <article class="panel panel-pad">
                            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-600/15 ring-inset">
                                <i data-lucide="{{ $feature['icon'] }}" class="h-5 w-5"></i>
                            </span>
                            <h3 class="card-title mt-4">{{ $feature['title'] }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-muted">{{ $feature['text'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="cara-penggunaan" class="mx-auto w-full max-w-6xl scroll-mt-8 px-5 py-14 sm:px-8 sm:py-16">
            <p class="eyebrow">Cara penggunaan</p>
            <h2 class="mt-3 text-[28px] font-semibold tracking-tight text-ink">Mulai dalam tiga langkah</h2>

            <ol class="mt-9 grid gap-4 md:grid-cols-3">
                @php
                    $steps = [
                        ['icon' => 'key-round', 'title' => 'Login dengan akun terdaftar', 'text' => 'Akun dibuat dan dikelola sesuai peranmu: Super Admin, Admin Pusat, Admin Rayon, atau Siswa.'],
                        ['icon' => 'map-pin', 'title' => 'Masuk ke konteks rayonmu', 'text' => 'Operator global memilih rayon aktif; Admin Rayon dan Siswa langsung berada pada rayonnya masing-masing.'],
                        ['icon' => 'layout-dashboard', 'title' => 'Akses fitur sesuai peranmu', 'text' => 'Dashboard dan menu menyesuaikan hak akses, sehingga data antar-rayon tetap terpisah dan aman.'],
                    ];
                @endphp
                @foreach ($steps as $index => $step)
                    <li class="panel panel-pad">
                        <div class="flex items-center justify-between">
                            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-600/15 ring-inset">
                                <i data-lucide="{{ $step['icon'] }}" class="h-5 w-5"></i>
                            </span>
                            <span class="text-[13px] font-semibold tracking-wide text-muted uppercase">Langkah {{ $index + 1 }}</span>
                        </div>
                        <h3 class="card-title mt-4">{{ $step['title'] }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-muted">{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="border-t border-line bg-brand-900 text-white">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-5 px-5 py-12 sm:px-8">
                <div class="max-w-xl">
                    <h2 class="text-[26px] font-semibold tracking-tight">Sudah memiliki akun RAYONKU?</h2>
                    <p class="mt-2 text-sm leading-relaxed text-brand-100/80">
                        Masuk untuk membuka dashboard rayonmu dan mengakses data, jadwal, piket, serta informasi terbaru.
                    </p>
                </div>
                @auth
                    <a href="{{ route('dashboard') }}" class="btn bg-white text-brand-900 shadow-sm hover:bg-brand-50">
                        Buka Dashboard
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="btn bg-white text-brand-900 shadow-sm hover:bg-brand-50">
                        Login Sekarang
                        <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                @endauth
            </div>
        </section>
    </main>

    <footer class="border-t border-line bg-white">
        <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-5 py-6 text-sm text-muted sm:px-8">
            <p><span class="font-bold tracking-tight text-ink">RAYONKU</span> — Satu Platform, Semua Informasi Rayon</p>
            <p>SMK Wikrama Bogor</p>
        </div>
    </footer>
</body>
</html>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - RAYONKU</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper text-ink antialiased lg:grid lg:grid-cols-[1.05fr_1fr]">
    <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand-900 px-12 py-10 text-white lg:flex">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-[10px] bg-white/10 text-[17px] font-bold ring-1 ring-white/20 ring-inset">R</span>
            <span class="leading-tight">
                <span class="block text-[16px] font-bold tracking-tight">RAYONKU</span>
                <span class="block text-xs text-brand-200">Satu Platform, Semua Informasi Rayon</span>
            </span>
        </div>

        <div class="max-w-md">
            <p class="text-[11px] font-semibold tracking-[0.18em] text-brand-200 uppercase">RAYONKU • SMK Wikrama Bogor</p>
            <h2 class="mt-4 text-[34px] leading-[1.15] font-semibold tracking-tight">
                Data siswa, jadwal pelajaran, dan piket seluruh rayon — dalam satu tempat.
            </h2>
            <div class="mt-6 h-px w-12 bg-brass-500"></div>
            <p class="mt-6 text-sm leading-relaxed text-brand-100/80">
                Platform informasi internal untuk admin dan siswa di seluruh rayon SMK Wikrama Bogor.
            </p>
        </div>

        <div class="space-y-3 text-sm text-brand-100">
            <p class="flex items-center gap-3">
                <i data-lucide="users" class="h-[18px] w-[18px] text-sky-300"></i>
                Data siswa terpusat per rayon, jurusan, dan rombel
            </p>
            <p class="flex items-center gap-3">
                <i data-lucide="calendar-days" class="h-[18px] w-[18px] text-amber-300"></i>
                Jadwal pelajaran dan event rayon
            </p>
            <p class="flex items-center gap-3">
                <i data-lucide="building-2" class="h-[18px] w-[18px] text-emerald-300"></i>
                Piket rayon dan toilet setiap hari
            </p>
        </div>
    </aside>

    <section class="flex items-center justify-center px-6 py-10">
        <div class="w-full max-w-[400px]">
            <div class="flex items-center gap-3 lg:hidden">
                <span class="flex h-9 w-9 items-center justify-center rounded-[10px] bg-brand-800 text-base font-bold text-white">R</span>
                <span class="text-base font-bold tracking-tight text-ink">RAYONKU</span>
            </div>

            <div class="mt-6 lg:mt-0">
                <h1 class="text-[28px] font-semibold tracking-tight text-ink">Selamat Datang</h1>
                <p class="mt-1.5 text-sm text-muted">Masuk dengan akun yang terdaftar.</p>
            </div>

            @if ($errors->any())
                <div class="mt-5 flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <p>{{ $errors->first() }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="login" class="field-label">Username</label>
                    <input
                        id="login"
                        name="login"
                        value="{{ old('login') }}"
                        required
                        autofocus
                        class="field"
                        placeholder="Masukkan username"
                    >
                </div>

                <div>
                    <label for="password" class="field-label">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        required
                        class="field"
                        placeholder="••••••••"
                    >
                </div>

                <button class="btn btn-primary w-full py-3">
                    Login
                </button>
            </form>

            <p class="mt-5 text-center text-xs text-muted">Akun siswa dibuat oleh admin rayon. Hubungi admin jika belum memiliki akun.</p>
            <p class="mt-3 text-center text-xs">
                <a href="{{ route('landing') }}" class="link-primary">Kenali RAYONKU</a>
            </p>
        </div>
    </section>
</body>
</html>

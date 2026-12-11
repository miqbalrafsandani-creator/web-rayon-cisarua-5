<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun Admin - RAYONKU</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rayonku.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper text-ink antialiased lg:grid lg:grid-cols-[1.05fr_1fr]">
    <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand-900 px-12 py-10 text-white lg:flex">
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center rounded-[10px] bg-white px-3 py-2 shadow-sm">
                <img src="{{ asset('images/logo-rayonku.png') }}" alt="RAYONKU" class="h-16 w-auto md:h-20">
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
                <img src="{{ asset('images/logo-rayonku.png') }}" alt="RAYONKU" class="h-16 w-auto md:h-20">
                <span class="text-base font-bold tracking-tight text-ink">RAYONKU</span>
            </div>

            <div class="mt-6 lg:mt-0">
                <h1 class="text-[28px] font-semibold tracking-tight text-ink">Buat Akun Admin</h1>
                <p class="mt-1.5 text-sm text-muted">Ketik nama rayon Anda. Jika rayon belum tersedia, rayon baru akan dibuat; jika sudah ada dan belum memiliki Admin, akun Anda terhubung ke rayon tersebut.</p>
            </div>

            @if ($errors->any())
                <div class="mt-5 flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <p>{{ $errors->first() }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route('register.admin.store') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="name" class="field-label">Nama Lengkap</label>
                    <input
                        id="name"
                        name="name"
                        value="{{ old('name') }}"
                        required
                        autofocus
                        class="field"
                        placeholder="Masukkan nama lengkap"
                    >
                    @error('name')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="username" class="field-label">Username</label>
                    <input
                        id="username"
                        name="username"
                        value="{{ old('username') }}"
                        required
                        class="field"
                        placeholder="Masukkan username"
                    >
                    @error('username')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="field-label">Email</label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        class="field"
                        placeholder="email@contoh.sch.id"
                    >
                    @error('email')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="rayon_name" class="field-label">Nama Rayon</label>
                    <input
                        id="rayon_name"
                        name="rayon_name"
                        value="{{ old('rayon_name') }}"
                        required
                        class="field"
                        placeholder="Masukkan nama rayon baru"
                    >
                    @error('rayon_name')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="rayon_group_id" class="field-label">Kelompok Rayon <span class="text-muted">(opsional)</span></label>
                    <select id="rayon_group_id" name="rayon_group_id" class="field">
                        <option value="">Tanpa kelompok</option>
                        @foreach ($rayonGroups as $rayonGroup)
                            <option value="{{ $rayonGroup->id }}" @selected((string) old('rayon_group_id') === (string) $rayonGroup->id)>{{ $rayonGroup->name }}</option>
                        @endforeach
                    </select>
                    @error('rayon_group_id')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="field-label">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        class="field"
                        placeholder="Minimal 8 karakter"
                    >
                    @error('password')
                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="field-label">Konfirmasi Password</label>
                    <input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        class="field"
                        placeholder="Ulangi password"
                    >
                </div>

                <button class="btn btn-primary w-full py-3">
                    Buat Akun Admin
                </button>
            </form>

            <p class="mt-5 text-center text-sm text-muted">
                Sudah memiliki akun?
                <a href="{{ route('login') }}" class="link-primary">Login</a>
            </p>
        </div>
    </section>
</body>
</html>

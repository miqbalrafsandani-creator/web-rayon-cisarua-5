@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl">
    <p class="eyebrow">Akun</p>
    <h1 class="page-title mt-1">Ubah Password</h1>
    <p class="page-subtitle">Perbarui password akun Anda secara berkala agar tetap aman.</p>

    @if (auth()->user()->must_change_password)
        <div class="mt-4 flex items-start gap-2.5 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
            <p>Anda wajib mengganti password sementara ini sebelum melanjutkan.</p>
        </div>
    @endif

    <div class="panel panel-pad mt-6">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label class="field-label">Password Saat Ini</label>
                <input type="password" name="current_password" required class="field">
            </div>

            <div>
                <label class="field-label">Password Baru</label>
                <input type="password" name="password" required class="field">
            </div>

            <div>
                <label class="field-label">Konfirmasi Password Baru</label>
                <input type="password" name="password_confirmation" required class="field">
            </div>

            <button class="btn btn-primary">
                Simpan Password
            </button>
        </form>
    </div>
</div>
@endsection

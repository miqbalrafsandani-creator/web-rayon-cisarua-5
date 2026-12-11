@extends('layouts.app')

@section('content')
@php
    $formatRupiah = function ($value) {
        $normalized = bcadd(number_format((float) $value, 2, '.', ''), '0', 2);
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value))) {
            $normalized = bcadd(trim($value), '0', 2);
        }
        $negative = str_starts_with($normalized, '-');
        $absolute = ltrim($normalized, '-');
        [$integerPart, $decimalPart] = array_pad(explode('.', $absolute, 2), 2, '00');
        $grouped = strrev(implode('.', str_split(strrev($integerPart), 3)));

        return ($negative ? '-' : '').'Rp'.$grouped.($decimalPart === '00' ? '' : ','.$decimalPart);
    };
@endphp
<div>
    <p class="eyebrow">Keuangan Rayon</p>
    <h1 class="page-title mt-1">Uang Kas</h1>
    <p class="page-subtitle">Catatan pemasukan dan pengeluaran uang kas rayon.</p>
</div>

<div class="panel panel-pad mt-6">
    <div class="grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-3">
        <div>
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Total Pemasukan</p>
            <p class="mt-1.5 text-[26px] leading-none font-semibold tracking-tight text-brand-800 tabular-nums">{{ $formatRupiah($totalIncome) }}</p>
        </div>
        <div>
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Total Pengeluaran</p>
            <p class="mt-1.5 text-[26px] leading-none font-semibold tracking-tight text-red-600 tabular-nums">{{ $formatRupiah($totalExpense) }}</p>
        </div>
        <div>
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Saldo Saat Ini</p>
            <p class="mt-1.5 text-[26px] leading-none font-semibold tracking-tight text-ink tabular-nums">{{ $formatRupiah($balance) }}</p>
        </div>
    </div>
</div>

@if (auth()->user()->isAdmin())
    <form method="POST" action="{{ route('cash.store') }}" class="mt-6 rounded-xl border border-dashed border-brand-600/40 bg-brand-50/40 p-5 sm:p-6">
        @csrf
        <p class="text-sm font-semibold text-ink">Tambah Transaksi Uang Kas</p>
        <div class="mt-4 grid gap-3 text-left md:grid-cols-2">
            <div>
                <label class="field-label" for="cash-type">Jenis Transaksi</label>
                <select id="cash-type" name="type" required class="field">
                    <option value="pemasukan" @selected(old('type') === 'pemasukan')>Pemasukan</option>
                    <option value="pengeluaran" @selected(old('type') === 'pengeluaran')>Pengeluaran</option>
                </select>
            </div>
            <div>
                <label class="field-label" for="cash-amount">Nominal (Rp)</label>
                <input id="cash-amount" type="number" min="1" step="1" name="amount" value="{{ old('amount') }}" required placeholder="Contoh: 50000" class="field">
            </div>
            <div>
                <label class="field-label" for="cash-date">Tanggal Transaksi</label>
                <input id="cash-date" type="date" name="transaction_date" value="{{ old('transaction_date', now()->format('Y-m-d')) }}" required class="field">
            </div>
            <div>
                <label class="field-label" for="cash-description">Keterangan</label>
                <input id="cash-description" name="description" value="{{ old('description') }}" required placeholder="Contoh: Iuran kas minggu ini" class="field">
            </div>
        </div>
        <div class="mt-4 flex justify-end">
            <button class="btn btn-primary">
                <i data-lucide="plus" class="h-4 w-4"></i>
                Tambah Transaksi
            </button>
        </div>
    </form>
@endif

<div class="panel mt-6 overflow-hidden">
    <div class="border-b border-line px-5 py-4 sm:px-6">
        <h2 class="card-title">Riwayat Transaksi</h2>
    </div>

    <form method="GET" action="{{ route('cash.index') }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4 sm:px-6">
        <div class="relative w-full sm:w-64">
            <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted"></i>
            <input name="search" value="{{ request('search') }}" placeholder="Cari keterangan..." class="field pl-10">
        </div>
        <select name="type" class="field w-auto">
            <option value="">Semua Jenis</option>
            <option value="pemasukan" @selected(request('type') === 'pemasukan')>Pemasukan</option>
            <option value="pengeluaran" @selected(request('type') === 'pengeluaran')>Pengeluaran</option>
        </select>
        <input type="date" name="date" value="{{ request('date') }}" class="field w-auto">
        <button type="submit" class="btn btn-ink">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Jenis Transaksi</th>
                    <th>Keterangan</th>
                    <th>Nominal</th>
                    @if (auth()->user()->isAdmin())
                        <th>Aksi</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($transactions as $transaction)
                    <tr>
                        <td class="whitespace-nowrap text-ink">{{ $transaction->transaction_date->translatedFormat('d M Y') }}</td>
                        <td>
                            @if ($transaction->type === 'pemasukan')
                                <span class="badge badge-emerald">Pemasukan</span>
                            @else
                                <span class="badge badge-rose">Pengeluaran</span>
                            @endif
                        </td>
                        <td class="text-ink-soft">{{ $transaction->description }}</td>
                        <td class="font-medium whitespace-nowrap {{ $transaction->type === 'pemasukan' ? 'text-brand-800' : 'text-red-600' }}">{{ $transaction->type === 'pemasukan' ? '+' : '-' }} {{ $formatRupiah($transaction->amount) }}</td>
                        @if (auth()->user()->isAdmin())
                            <td>
                                <div class="flex items-center gap-3">
                                    <a class="link-primary" href="{{ route('cash.edit', $transaction) }}">Edit</a>
                                    <form class="inline" method="POST" action="{{ route('cash.destroy', $transaction) }}" onsubmit="return confirm('Hapus transaksi ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="link-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ auth()->user()->isAdmin() ? 5 : 4 }}" class="empty-state"><i data-lucide="wallet" class="mx-auto mb-2 block h-6 w-6 text-brand-600"></i><span>Belum ada transaksi uang kas.</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($transactions->hasPages())
        <div class="pagination-wrap border-t border-line px-5 py-4">{{ $transactions->links() }}</div>
    @endif
</div>
@endsection

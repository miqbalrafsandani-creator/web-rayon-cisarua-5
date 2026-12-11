@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl">
    <p class="eyebrow">Uang Kas</p>
    <h1 class="page-title mt-1">Tambah Transaksi Uang Kas</h1>
    <p class="page-subtitle">Catat pemasukan atau pengeluaran uang kas rayon.</p>

    <form method="POST" action="{{ route('cash.store') }}" class="panel panel-pad mt-6">
        @csrf
        <div class="space-y-5">
            <div>
                <label class="field-label">Jenis Transaksi</label>
                <select name="type" required class="field">
                    <option value="pemasukan" @selected(old('type') === 'pemasukan')>Pemasukan</option>
                    <option value="pengeluaran" @selected(old('type') === 'pengeluaran')>Pengeluaran</option>
                </select>
            </div>
            <div>
                <label class="field-label">Nominal (Rp)</label>
                <input type="number" min="1" step="1" name="amount" value="{{ old('amount') }}" required placeholder="Contoh: 50000" class="field">
            </div>
            <div>
                <label class="field-label">Tanggal Transaksi</label>
                <input type="date" name="transaction_date" value="{{ old('transaction_date', now()->format('Y-m-d')) }}" required class="field">
            </div>
            <div>
                <label class="field-label">Keterangan</label>
                <input name="description" value="{{ old('description') }}" required placeholder="Contoh: Iuran kas minggu ini" class="field">
            </div>
        </div>
        <div class="mt-7 flex justify-end gap-3 border-t border-line pt-5">
            <a href="{{ route('cash.index') }}" class="btn btn-secondary">Batal</a>
            <button class="btn btn-primary">Simpan Transaksi</button>
        </div>
    </form>
</div>
@endsection

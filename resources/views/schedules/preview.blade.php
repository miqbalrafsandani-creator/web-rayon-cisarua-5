@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Jadwal Pelajaran</p>
        <h1 class="page-title mt-1">{{ $schedule->title }}</h1>
        <p class="page-subtitle">{{ $schedule->file_name }} &bull; oleh {{ $schedule->uploader?->name ?? 'Admin' }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('schedules.download', $schedule) }}" class="btn btn-secondary">
            <i data-lucide="download" class="h-4 w-4"></i>
            Unduh
        </a>
        <a href="{{ route('schedules.index') }}" class="btn btn-secondary">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali
        </a>
    </div>
</div>

@if ($previewError)
    <div class="alert alert-error mt-6" role="alert">
        <i data-lucide="circle-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0"></i>
        <p class="font-medium">{{ $previewError }}</p>
    </div>
@endif

@if ($mode === 'pdf')
    <div class="panel mt-6 overflow-hidden">
        <iframe src="{{ route('schedules.file', $schedule) }}#toolbar=1&navpanes=0" title="Pratinjau jadwal PDF: {{ $schedule->title }}" class="h-[75vh] min-h-[420px] w-full bg-white"></iframe>
    </div>
    <p class="mt-3 text-sm text-muted">Bila pratinjau tidak tampil di peramban Anda, gunakan tombol Unduh untuk membuka file aslinya.</p>
@elseif ($mode === 'xlsx' && $rows !== [])
    <div class="panel mt-6 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="data-table min-w-full">
                <tbody>
                    @foreach ($rows as $rowIndex => $row)
                        <tr>
                            @foreach ($row as $cell)
                                @if ($rowIndex === 0)
                                    <th class="border border-line bg-brand-700 px-3 py-2 text-left text-[13px] font-semibold whitespace-nowrap text-white">{{ $cell }}</th>
                                @else
                                    <td class="border border-line/70 px-3 py-2 text-[13px] whitespace-nowrap text-ink">{{ $cell !== '' ? $cell : '-' }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <p class="mt-3 text-sm text-muted">Menampilkan isi file Excel sebagai tabel. Gunakan tombol Unduh untuk mendapatkan file aslinya.</p>
@elseif ($mode === 'xlsx')
    <div class="panel mt-6">
        <p class="empty-block">File Excel tidak berisi data yang dapat ditampilkan.</p>
    </div>
@endif
@endsection

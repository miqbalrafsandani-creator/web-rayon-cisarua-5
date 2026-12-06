<div class="grid gap-8 lg:grid-cols-2">
    <div class="space-y-5">
        <div>
            <label class="field-label">Nama Event</label>
            <input name="title" value="{{ old('title', $event->title ?? '') }}" required placeholder="Contoh: Kerja Bakti Rayon" class="field">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="field-label">Tanggal</label>
                <input type="date" name="event_date" value="{{ old('event_date', isset($event) ? $event->starts_at->format('Y-m-d') : '') }}" required class="field">
            </div>
            <div>
                <label class="field-label">Waktu</label>
                <input type="time" name="event_time" value="{{ old('event_time', isset($event) ? $event->starts_at->format('H:i') : '08:00') }}" required class="field">
            </div>
        </div>

        <div>
            <label class="field-label">Lokasi</label>
            <input name="location" value="{{ old('location', $event->location ?? '') }}" placeholder="Contoh: Halaman Rayon" class="field">
        </div>

        <div>
            <label class="field-label">Deskripsi</label>
            <textarea name="description" rows="5" required placeholder="Tulis deskripsi kegiatan..." class="field">{{ old('description', $event->description ?? '') }}</textarea>
        </div>

        <label class="flex items-center gap-2.5 text-sm text-ink">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $event->is_published ?? true)) class="h-4 w-4 rounded border-line accent-brand-700">
            Tampilkan ke siswa
        </label>
    </div>

    <div class="space-y-5">
        <div>
            <label class="field-label">Foto Event</label>
            <div class="dropzone">
                <div data-upload-placeholder-for="eventBanner">
                    <i data-lucide="image" class="h-7 w-7 text-brand-600"></i>
                    <p class="mt-3 text-sm font-semibold text-ink">Pilih foto untuk ditampilkan</p>
                    <p class="mt-1 text-xs text-muted">JPG, PNG, WEBP - maks 5 MB</p>
                </div>
                <img data-upload-preview-for="eventBanner" alt="Pratinjau foto event" class="mt-3 hidden max-h-44 rounded-lg shadow-sm">
                <input id="eventBanner" data-upload-input type="file" name="banner" accept=".jpg,.jpeg,.png,.webp" class="field-file mt-4 max-w-xs">
                <button type="button" class="btn btn-secondary btn-sm mt-3 hidden" data-cancel-upload="eventBanner">Batal</button>
                @if (isset($event) && $event->banner_path)
                    <p class="mt-2.5 text-xs font-medium text-brand-700">Banner saat ini tersimpan</p>
                @endif
            </div>
        </div>

        <div>
            <label class="field-label">Lampiran File (opsional)</label>
            <div class="dropzone">
                <i data-lucide="paperclip" class="h-6 w-6 text-brand-600"></i>
                <p class="mt-3 text-sm font-semibold text-ink">Pilih file lampiran</p>
                <p class="mt-1 text-xs text-muted">PDF, DOCX, XLSX, XLS, CSV, ODS - maks 10 MB</p>
                <input id="eventAttachment" data-upload-input type="file" name="attachment" accept=".pdf,.doc,.docx,.xlsx,.xls,.csv,.ods" class="field-file mt-4 max-w-xs">
                <button type="button" class="btn btn-secondary btn-sm mt-3 hidden" data-cancel-upload="eventAttachment">Batal</button>
                <p data-upload-status-for="eventAttachment" class="mt-2 block text-xs font-medium text-brand-700"></p>
                @if (isset($event) && $event->attachment_name)
                    <p class="mt-2.5 text-xs font-medium text-brand-700">Lampiran saat ini: {{ $event->attachment_name }}</p>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="mt-8 flex justify-end gap-3 border-t border-line pt-5">
    <a href="{{ route('events.index') }}" class="btn btn-secondary">Batal</a>
    <button class="btn btn-primary">
        {{ $buttonText }}
    </button>
</div>

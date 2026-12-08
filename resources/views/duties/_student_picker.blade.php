@php
    $selectedStudent = null;
    $rayonId = $duty->rayon_id ?? app(\App\Support\CurrentRayon::class)->id();

    if (old('student_id')) {
        $selectedStudent = \App\Models\Student::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->find(old('student_id'));
    } elseif (isset($duty)) {
        $selectedStudent = $duty->student;

        if (! $selectedStudent && $duty->members) {
            $selectedStudent = \App\Models\Student::query()
                ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
                ->where('full_name', $duty->members)
                ->first();
        }
    }
@endphp

<div data-student-picker data-endpoint="{{ route('students.search') }}" class="relative w-full min-w-0">
    <input type="hidden" name="student_id" data-student-id value="{{ old('student_id', $selectedStudent?->id) }}">
    <i data-lucide="search" class="pointer-events-none absolute top-3 left-3.5 h-4 w-4 text-muted"></i>
    <input
        type="text"
        data-student-search
        value="{{ $selectedStudent?->full_name }}"
        autocomplete="off"
        required
        placeholder="Masukkan nama atau NIS siswa"
        class="field pl-10"
    >
    <div data-student-results class="absolute z-20 mt-1.5 hidden max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-white py-1.5 shadow-panel"></div>
    <p data-student-info class="mt-1.5 text-xs font-medium text-brand-700">
        @if ($selectedStudent)
            NIS {{ $selectedStudent->nis }} &bull; {{ $selectedStudent->class_level }} {{ $selectedStudent->major }} &bull; {{ $selectedStudent->rombel }}
        @endif
    </p>
</div>

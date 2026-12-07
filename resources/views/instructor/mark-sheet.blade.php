@extends('layouts.dashboard')

@section('title', 'Mark sheet - ' . $course->title)
@section('page_title', 'Mark sheet')

@section('breadcrumbs')
    <span class="opacity-50">/</span>
    <a href="{{ auth()->user()->isAdmin() ? route('admin.courses.show', $course) : route('instructor.courses.show', $course) }}" class="hover:underline">{{ $course->title }}</a>
    <span class="opacity-50">/</span>
    <span style="color: var(--od-fg);" class="font-medium">Mark sheet</span>
@endsection

@section('content')
@php
    $complete = $rows->filter(fn ($r) => $r['grade'] !== null)->count();
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
<div class="space-y-5">
    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold" style="color: var(--od-fg);">{{ $course->title }}</h1>
            <p class="od-meta mt-1">
                {{ $rows->count() }} {{ Str::plural('student', $rows->count()) }}
                &bull; {{ $modules->count() }} {{ Str::plural('module', $modules->count()) }}
                @if($rows->isNotEmpty() && $modules->isNotEmpty())
                    &bull; {{ $complete }} of {{ $rows->count() }} fully marked
                @endif
            </p>
        </div>
        @if($intakes->count() > 1)
            <form method="GET" class="flex items-end gap-2">
                <div>
                    <label for="intake" class="od-form-label">Intake</label>
                    <select id="intake" name="intake" class="od-input" onchange="this.form.submit()">
                        <option value="">All intakes</option>
                        @foreach($intakes as $intake)
                            <option value="{{ $intake->id }}" @selected($intakeId === $intake->id)>{{ $intake->name }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="od-btn od-btn-secondary">Show</button></noscript>
            </form>
        @endif
    </div>

    @if($errors->any())
        <div class="p-4 od-toast-danger" role="alert">{{ $errors->first() }} Nothing was saved; the marks you typed are still in the boxes.</div>
    @endif

    @if($modules->isEmpty())
        <div class="od-card p-6">
            <p class="font-medium" style="color: var(--od-fg);">This course has no modules yet.</p>
            <p class="od-meta mt-1">Marks are entered per module. Add the modules first, then come back here.</p>
            <a href="{{ route('instructor.courses.show', $course) }}" class="od-btn od-btn-primary mt-4"><i class="fas fa-layer-group mr-1"></i> Open the course builder</a>
        </div>
    @elseif($rows->isEmpty())
        <div class="od-card p-6">
            <p class="font-medium" style="color: var(--od-fg);">No students on {{ $intakeId ? 'this intake' : 'this course' }} yet.</p>
            <p class="od-meta mt-1">Students appear here as soon as they are enrolled.</p>
            @if(auth()->user()->isAdmin())
                <a href="{{ route('admin.enrollments.create', ['course' => $course->id]) }}" class="od-btn od-btn-primary mt-4"><i class="fas fa-user-plus mr-1"></i> Enrol a student</a>
            @endif
        </div>
    @else
        <p class="text-sm" style="color: var(--od-muted);">
            Type each student's mark out of 100 for every module, then press Save marks. Leave a box empty if that module is not marked yet.
            The overall mark is the average of the modules once all {{ $modules->count() }} have a mark. The pass mark is {{ \App\Support\TevetaGrade::PASS_MARK }}%.
            Marks entered here replace any grade from online quizzes and assignments.
        </p>

        <form method="POST" action="{{ route('instructor.courses.marks.update', array_filter(['course' => $course->id, 'intake' => $intakeId])) }}" id="mark-sheet">
            @csrf
            <div class="od-card overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left" style="color: var(--od-muted);">
                            <th scope="col" class="px-4 py-3 font-semibold sticky left-0 z-10" style="background: var(--od-surface); min-width: 9rem;">Student</th>
                            @foreach($modules as $i => $module)
                                <th scope="col" class="px-2 py-3 font-semibold text-center align-bottom" style="min-width: 5.5rem;" title="{{ $module->title }}">
                                    <span class="block">M{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="block text-xs font-normal leading-tight mx-auto" style="max-width: 7rem;">{{ Str::limit($module->title, 28) }}</span>
                                </th>
                            @endforeach
                            <th scope="col" class="px-4 py-3 font-semibold text-right" style="min-width: 7.5rem;">Overall</th>
                            <th scope="col" class="px-4 py-3 font-semibold" style="min-width: 7rem;">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php $e = $row['enrollment']; @endphp
                            <tr class="border-t" style="border-color: var(--od-border);" data-row>
                                <th scope="row" class="px-4 py-2 text-left font-normal sticky left-0 z-10" style="background: var(--od-surface);">
                                    <span class="block font-medium" style="color: var(--od-fg);">{{ $e->user->full_name }}</span>
                                    <span class="block text-xs" style="color: var(--od-muted);">{{ ['in_person' => 'In-Person', 'online' => 'Online', 'hybrid' => 'Hybrid'][$e->mode] ?? 'In-Person' }}</span>
                                </th>
                                @foreach($modules as $module)
                                    <td class="px-2 py-2 text-center">
                                        <input type="text" inputmode="decimal" autocomplete="off"
                                               name="marks[{{ $e->id }}][{{ $module->id }}]"
                                               value="{{ old("marks.{$e->id}.{$module->id}", $row['marks'][$module->id] ?? '') }}"
                                               class="od-input text-center tabular-nums" style="width: 4.5rem; min-height: 44px; padding-left: .25rem; padding-right: .25rem;"
                                               aria-label="{{ $e->user->full_name }}, {{ $module->title }}, mark out of 100" data-mark>
                                    </td>
                                @endforeach
                                <td class="px-4 py-2 text-right tabular-nums" data-overall>
                                    @if($row['grade'])
                                        <span class="font-semibold" style="color: var(--od-fg);">{{ $num($row['sheet']['average']) }}%</span>
                                    @elseif($row['sheet'])
                                        <span style="color: var(--od-muted);">{{ $row['sheet']['marked'] }} of {{ $row['sheet']['modules'] }} marked</span>
                                    @elseif($row['other_grade'] !== null)
                                        <span style="color: var(--od-muted);" title="From online quizzes and assignments, or typed on the enrolment">{{ $num($row['other_grade']) }}% so far</span>
                                    @else
                                        <span style="color: var(--od-muted);">Not marked</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2" data-grade>
                                    @if($row['grade'])
                                        <span class="od-badge {{ $row['grade'] === 'Fail' ? 'od-badge-danger' : 'od-badge-success' }}">{{ $row['grade'] }}</span>
                                    @else
                                        <span style="color: var(--od-muted);">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center gap-3 mt-4">
                <button type="submit" class="od-btn od-btn-primary"><i class="fas fa-save mr-1"></i> Save marks</button>
                <span class="text-sm" style="color: var(--od-muted);" id="unsaved" hidden>Some marks are not saved yet.</span>
            </div>
        </form>
    @endif
</div>

@if($modules->isNotEmpty() && $rows->isNotEmpty())
@push('scripts')
<script>
(function () {
    // Works out each row's overall mark and grade as marks are typed, the same way the server does on save
    const form = document.getElementById('mark-sheet');
    const modules = {{ $modules->count() }};
    const bands = @json(\App\Support\TevetaGrade::BANDS);
    let dirty = false;
    const gradeFor = m => Object.entries(bands).find(([, low]) => m >= low)?.[0] ?? 'Fail';
    const fmt = n => String(Math.round(n * 100) / 100);
    const invalid = v => v !== '' && (isNaN(Number(v)) || Number(v) < 0 || Number(v) > 100);
    const muted = t => `<span style="color: var(--od-muted);">${t}</span>`;

    form.addEventListener('input', e => {
        if (!e.target.matches('[data-mark]')) return;
        dirty = true;
        document.getElementById('unsaved').hidden = false;
        e.target.setAttribute('aria-invalid', invalid(e.target.value.trim()) ? 'true' : 'false');
        e.target.style.borderColor = invalid(e.target.value.trim()) ? 'var(--od-danger)' : '';
        const row = e.target.closest('[data-row]');
        const values = [...row.querySelectorAll('[data-mark]')].map(i => i.value.trim()).filter(v => v !== '');
        const overall = row.querySelector('[data-overall]'), grade = row.querySelector('[data-grade]');
        if (values.some(invalid)) {
            overall.innerHTML = '<span style="color: var(--od-danger);">Marks are 0 to 100</span>'; grade.innerHTML = muted('-');
        } else if (values.length === modules) {
            const avg = values.map(Number).reduce((a, b) => a + b, 0) / modules, g = gradeFor(avg);
            overall.innerHTML = `<span class="font-semibold" style="color: var(--od-fg);">${fmt(avg)}%</span>`;
            grade.innerHTML = `<span class="od-badge ${g === 'Fail' ? 'od-badge-danger' : 'od-badge-success'}">${g}</span>`;
        } else {
            overall.innerHTML = muted(values.length ? `${values.length} of ${modules} marked` : 'Not marked');
            grade.innerHTML = muted('-');
        }
    });
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
@endpush
@endif
@endsection

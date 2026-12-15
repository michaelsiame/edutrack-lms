@extends('layouts.dashboard')

@section('title', 'Preview result: ' . $quiz->title)
@section('page_title', 'Preview result')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/student-design.css') }}?v={{ filemtime(public_path('assets/css/student-design.css')) }}">
@endpush

@section('content')
<div class="od-page -m-4 md:-m-6 lg:-m-8 p-4 md:p-6 lg:p-8 min-h-full">
    <div class="max-w-4xl mx-auto space-y-4">
        <div class="od-card">
            <p class="od-meta mb-1">Staff preview. Nothing was saved.</p>
            <h1 class="od-h2">{{ $quiz->title }}</h1>
            <p class="text-2xl font-bold od-num mt-2" style="color: var(--od-fg);">{{ $result['earned'] }} of {{ $result['total'] }} marks ({{ rtrim(rtrim(number_format($result['score'], 2), '0'), '.') }}%)</p>
            <div class="flex flex-wrap gap-2 mt-4">
                <a href="{{ route('instructor.quizzes.preview', $quiz) }}" class="od-btn od-btn-primary">Try it again</a>
                <a href="{{ route('instructor.quizzes.show', $quiz) }}" class="od-btn od-btn-ghost">Back to the quiz</a>
            </div>
        </div>

        @foreach($result['rows'] as $i => $row)
            @php($q = $row['question'])
            <div class="od-card">
                <p class="text-sm font-medium" style="color: var(--od-fg);">{{ $i + 1 }}. {{ $q->question_text }}</p>
                <p class="text-sm mt-2" style="color: {{ $row['is_correct'] ? 'var(--od-green)' : 'var(--od-danger)' }};">
                    <strong>{{ $row['is_correct'] ? 'Right' : 'Wrong' }}</strong>, {{ $row['points_earned'] }} of {{ $q->points }}.
                    Your answer:
                    @if($q->question_type === 'Multiple Choice')
                        {{ optional($q->options->firstWhere('id', $row['selected_option_id']))->option_text ?? 'none' }}
                    @else
                        {{ $row['answer_text'] !== null && $row['answer_text'] !== '' ? $row['answer_text'] : 'none' }}
                    @endif
                </p>
                <p class="text-sm mt-1" style="color: var(--od-muted);">
                    Accepted:
                    @if($q->question_type === 'Multiple Choice')
                        {{ optional($q->options->firstWhere('is_correct', true))->option_text }}
                    @elseif($q->question_type === 'Essay')
                        marked by hand
                    @else
                        {{ implode(' or ', $q->acceptedAnswers()) }}
                    @endif
                </p>
            </div>
        @endforeach
    </div>
</div>
@endsection

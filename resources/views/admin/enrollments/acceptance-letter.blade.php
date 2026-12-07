@extends('layouts.dashboard')

@section('title','Acceptance Letter - Admin')
@section('page_title','Acceptance Letter')

@section('content')
<div class="max-w-2xl mx-auto">
    <a href="{{ route('admin.enrollments.index') }}" class="od-btn od-btn-secondary od-btn-sm mb-4">&larr; Back to Enrolments</a>

    @if($errors->any())
        <div class="mb-4 p-4 od-toast-danger">{{ $errors->first() }}</div>
    @endif

    <div class="od-card p-6">
        <table class="w-full text-sm mb-5">
            <tr>
                <td class="py-1 pr-4 text-gray-500 dark:text-gray-400 w-32">Student</td>
                <td class="py-1 font-medium">{{ $enrollment->user?->full_name ?? 'Unknown' }}</td>
            </tr>
            <tr>
                <td class="py-1 pr-4 text-gray-500 dark:text-gray-400">Course</td>
                <td class="py-1 font-medium">{{ $enrollment->course?->title ?? 'Unknown course' }}</td>
            </tr>
            @if($enrollment->acceptanceLetter)
            <tr>
                <td class="py-1 pr-4 text-gray-500 dark:text-gray-400">Ref No</td>
                <td class="py-1 font-medium">{{ $enrollment->acceptanceLetter->reference_no }}</td>
            </tr>
            @endif
        </table>

        <form action="{{ route('admin.enrollments.acceptance-letter', $enrollment) }}" method="GET" class="space-y-4">
            <div>
                <label for="commencement_date" class="od-form-label">Commencement date</label>
                <input type="date" id="commencement_date" name="commencement_date" class="od-input w-full" style="max-width: 16rem;"
                       value="{{ old('commencement_date', $suggested) }}" required>
            </div>
            <button type="submit" class="od-btn od-btn-primary">
                <i class="fas fa-file-pdf mr-1" aria-hidden="true"></i> Download letter
            </button>
            <p class="text-xs text-gray-500 dark:text-gray-400">The letter downloads as a PDF with this date on it. You can come back and print it again with a different date.</p>
        </form>
    </div>
</div>
@endsection

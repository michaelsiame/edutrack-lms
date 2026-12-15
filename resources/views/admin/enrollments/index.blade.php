@extends('layouts.dashboard')

@section('title','Enrolments - Admin')
@section('page_title','Enrolments')

@section('content')
<div class="max-w-6xl mx-auto">
 @if(session('success'))
 <div class="mb-4 p-4 od-toast-success">{{ session('success') }}</div>
 @endif
 @if(session('error'))
 <div class="mb-4 p-4 od-toast-danger">{{ session('error') }}</div>
 @endif

 <div class="flex justify-end gap-2 mb-4">
 @if(request()->filled('course'))
 <a href="{{ route('instructor.courses.marks', request('course')) }}" class="od-btn od-btn-secondary od-btn-sm">
 <i class="fas fa-table mr-1"></i> Mark sheet
 </a>
 @endif
 <a href="{{ route('admin.enrollments.create') }}" class="od-btn od-btn-primary od-btn-sm">
 <i class="fas fa-user-plus mr-1"></i> Enrol a Student
 </a>
 </div>

 <!-- Filters -->
 <div class="od-card p-4 mb-6">
 <form action="{{ route('admin.enrollments.index') }}" method="GET" class="flex flex-wrap items-end gap-4">
 <div>
 <label class="od-form-label">Course</label>
 <select name="course"
 class="od-input">
 <option value="">All Courses</option>
 @foreach($courses as $course)
 <option value="{{ $course->id }}" {{ request()->filled('course') && request('course') == $course->id ?'selected' :'' }}>{{ $course->title }}</option>
 @endforeach
 </select>
 </div>
 <div>
 <label class="od-form-label">Status</label>
 <select name="status"
 class="od-input">
 <option value="">All</option>
 <option value="Enrolled" {{ request('status') ==='Enrolled' ?'selected' :'' }}>Enrolled</option>
 <option value="In Progress" {{ request('status') ==='In Progress' ?'selected' :'' }}>In Progress</option>
 <option value="Completed" {{ request('status') ==='Completed' ?'selected' :'' }}>Completed</option>
 <option value="Dropped" {{ request('status') ==='Dropped' ?'selected' :'' }}>Dropped</option>
 </select>
 </div>
 <div>
 <label class="od-form-label">From</label>
 <input type="date" name="from" value="{{ request('from') }}"
 class="od-input">
 </div>
 <div>
 <label class="od-form-label">To</label>
 <input type="date" name="to" value="{{ request('to') }}"
 class="od-input">
 </div>
 <div>
 <label class="od-form-label">Search</label>
 <input type="text" name="search" value="{{ request('search') }}" placeholder="Student name/email"
 class="od-input">
 </div>
 <button type="submit" class="od-btn od-btn-primary od-btn-sm">Filter</button>
 <a href="{{ route('admin.enrollments.index') }}" class="od-btn od-btn-secondary od-btn-sm">Clear</a>
 <a href="{{ route('admin.reports.export', 'enrollments') }}?{{ http_build_query(request()->only(['from','to','status','course'])) }}" class="od-btn od-btn-success od-btn-sm">
 <i class="fas fa-download mr-1"></i>CSV
 </a>
 </form>
 </div>

 <div class="od-card" style="padding: 0; overflow: hidden;">
 <div class="overflow-x-auto">
 <table class="od-table min-w-[640px]">
 <thead >
 <tr>
 <th class="px-4 py-3 text-left" scope="col">Student</th>
 <th class="px-4 py-3 text-left" scope="col">Course</th>
 <th class="px-4 py-3 text-left" scope="col">Status</th>
 <th class="px-4 py-3 text-left" scope="col">Progress</th>
 <th class="px-4 py-3 text-left" scope="col">Payment</th>
 <th class="px-4 py-3 text-right" scope="col">Actions</th>
 </tr>
 </thead>
 <tbody >
 @forelse($enrollments as $enrollment)
 <tr >
 <td class="px-4 py-3">
 <div class="font-medium" style="color: var(--od-fg);">{{ $enrollment->user?->full_name ??'Unknown' }}</div>
 <div class="text-xs text-gray-500">{{ $enrollment->user?->email ??'-' }}</div>
 </td>
 <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $enrollment->course->title }}</td>
 <td class="px-4 py-3">
 @php
 $statusClass = match($enrollment->enrollment_status) {
 'Completed' => 'bg-success-100 text-success-800 dark:bg-success-900/30 dark:text-success-400',
 'In Progress' => 'bg-primary-100 text-primary-800 dark:bg-primary-900/30 dark:text-primary-400',
 'Dropped' => 'bg-danger-100 text-danger-800 dark:bg-danger-900/30 dark:text-danger-400',
 default => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
 };
 $modeClass = match($enrollment->mode) {
 'in_person' => 'bg-secondary-100 text-secondary-800 dark:bg-secondary-900/30 dark:text-secondary-400',
 'hybrid' => 'bg-info-100 text-info-800 dark:bg-info-900/30 dark:text-info-400',
 default => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
 };
 @endphp
 <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $statusClass }}">
 {{ $enrollment->enrollment_status }}
 </span>
 @if($enrollment->mode !== 'online')
 <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $modeClass }} ml-1">
 {{ $enrollment->modeLabel() }}
 </span>
 @endif
 </td>
 <td class="px-4 py-3">
 <div class="w-24 bg-gray-200 rounded-full h-1.5">
 <div class="bg-primary-600 h-1.5 rounded-full" style="width: {{ $enrollment->progress }}%"></div>
 </div>
 <span class="text-xs text-gray-500">{{ $enrollment->progress }}%</span>
 </td>
 <td class="px-4 py-3">
 <div class="text-xs">
 <span class="{{ $enrollment->isFullyPaid() ? 'text-success-600 dark:text-success-400' : 'text-warning-600 dark:text-warning-400' }}">
 {{ setting('currency', 'ZMW') }} {{ number_format($enrollment->amount_paid, 2) }}
 </span>
 <span class="text-gray-400 dark:text-gray-500">/ {{ setting('currency', 'ZMW') }} {{ number_format($enrollment->course->discount_price ?? $enrollment->course->price, 2) }}</span>
 </div>
 @if($enrollment->certificate_blocked)
 <span class="text-xs text-danger-500">Cert blocked</span>
 @endif
 </td>
 <td class="px-4 py-3 text-right">
 <a href="{{ route('admin.enrollments.acceptance-letter', $enrollment) }}" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-secondary-600 hover:text-secondary-700 hover:bg-secondary-50 dark:hover:bg-secondary-900/20 rounded-lg mr-1" aria-label="Generate acceptance letter" title="Generate acceptance letter">
 <i class="fas fa-file-pdf" aria-hidden="true"></i>
 </a>
 @if($enrollment->user)
 <a href="{{ route('admin.users.transcript', $enrollment->user) }}" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-primary-600 hover:text-primary-700 hover:bg-primary-50 dark:hover:bg-primary-900/20 rounded-lg mr-1" aria-label="Download transcript for {{ $enrollment->user->full_name }}" title="Download transcript">
 <i class="fas fa-scroll" aria-hidden="true"></i>
 </a>
 @endif
 @if($enrollment->certificate)
 <a href="{{ route('certificates.download', $enrollment->certificate) }}" target="_blank" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-success-600 hover:text-success-700 hover:bg-success-50 dark:hover:bg-success-900/20 rounded-lg mr-1" aria-label="Download certificate {{ $enrollment->certificate->certificate_number }}" title="Download certificate {{ $enrollment->certificate->certificate_number }}">
 <i class="fas fa-award" aria-hidden="true"></i>
 </a>
 @elseif($enrollment->certificate_blocked)
 <span class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-gray-400 mr-1 cursor-not-allowed" title="Certificate blocked until fees are paid (untick Block Certificate under Edit to override)">
 <i class="fas fa-award" aria-hidden="true"></i>
 </span>
 @elseif($enrollment->enrollment_status !== 'Dropped')
 <form action="{{ route('admin.enrollments.issue-certificate', $enrollment) }}" method="POST" class="inline" data-confirm-ok="Generate" data-confirm="{{ $enrollment->enrollment_status === 'Completed' ? 'Generate the certificate for '.($enrollment->user?->full_name ?? 'this student') : 'Mark '.($enrollment->user?->full_name ?? 'this student').' as completed and generate the certificate' }}">
 @csrf
 <button type="submit" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-primary-600 hover:text-primary-700 hover:bg-primary-50 dark:hover:bg-primary-900/20 rounded-lg mr-1" aria-label="Generate certificate" title="Generate certificate">
 <i class="fas fa-certificate" aria-hidden="true"></i>
 </button>
 </form>
 @endif
 <button onclick="toggleEditEnrollment({{ $enrollment->id }})" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-primary-600 hover:text-primary-700 hover:bg-primary-50 dark:hover:bg-primary-900/20 rounded-lg mr-1" aria-label="Edit enrollment">
 <i class="fas fa-edit" aria-hidden="true"></i>
 </button>
 <form action="{{ route('admin.enrollments.destroy', $enrollment) }}" method="POST" class="inline" data-confirm="Delete this enrollment">
 @csrf
 @method('DELETE')
 <button type="submit" class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] text-danger-600 hover:text-danger-700 hover:bg-danger-50 dark:hover:bg-danger-900/20 rounded-lg" aria-label="Delete enrollment">
 <i class="fas fa-trash" aria-hidden="true"></i>
 </button>
 </form>
 </td>
 </tr>
 <!-- Edit Form -->
 <tr id="edit-enrollment-{{ $enrollment->id }}" class="hidden bg-gray-50 dark:bg-gray-700/30">
 <td colspan="6" class="px-4 py-4">
 <form action="{{ route('admin.enrollments.update', $enrollment) }}" method="POST" class="flex flex-wrap items-end gap-3">
 @csrf
 @method('PUT')
 <div>
 <label class="od-form-label">Status</label>
 <select name="enrollment_status" required
 class="od-input">
 <option value="Enrolled" {{ $enrollment->enrollment_status ==='Enrolled' ?'selected' :'' }}>Enrolled</option>
 <option value="In Progress" {{ $enrollment->enrollment_status ==='In Progress' ?'selected' :'' }}>In Progress</option>
 <option value="Completed" {{ $enrollment->enrollment_status ==='Completed' ?'selected' :'' }}>Completed</option>
 <option value="Dropped" {{ $enrollment->enrollment_status ==='Dropped' ?'selected' :'' }}>Dropped</option>
 <option value="Expired" {{ $enrollment->enrollment_status ==='Expired' ?'selected' :'' }}>Expired</option>
 </select>
 </div>
 <div>
 <label class="od-form-label">Mode</label>
 <select name="mode" required class="od-input">
 <option value="online" {{ $enrollment->mode ==='online' ?'selected' :'' }}>Online</option>
 <option value="in_person" {{ $enrollment->mode ==='in_person' ?'selected' :'' }}>In-Person</option>
 <option value="hybrid" {{ $enrollment->mode ==='hybrid' ?'selected' :'' }}>Hybrid</option>
 </select>
 </div>
 <div>
 <label class="od-form-label">Funding</label>
 <select name="funding_source" required class="od-input funding-source-select" data-enrollment="{{ $enrollment->id }}">
 <option value="self" {{ $enrollment->funding_source ==='self' ?'selected' :'' }}>Self</option>
 <option value="cdf" {{ $enrollment->funding_source ==='cdf' ?'selected' :'' }}>CDF</option>
 <option value="bursary" {{ $enrollment->funding_source ==='bursary' ?'selected' :'' }}>Bursary</option>
 <option value="employer" {{ $enrollment->funding_source ==='employer' ?'selected' :'' }}>Employer</option>
 </select>
 </div>
 <div id="cdf-constituency-{{ $enrollment->id }}" class="{{ $enrollment->funding_source === 'cdf' ? '' : 'hidden' }}">
 <label class="od-form-label">Constituency</label>
 <input type="text" name="cdf_constituency" value="{{ $enrollment->cdf_constituency }}" class="od-input w-40" placeholder="Constituency">
 </div>
 <div>
 <label class="od-form-label">Sponsor ref</label>
 <input type="text" name="sponsor_reference" value="{{ $enrollment->sponsor_reference }}" class="od-input w-32" placeholder="Reference">
 </div>
 <div>
 <label class="od-form-label">Progress %</label>
 <input type="number" name="progress" value="{{ $enrollment->progress }}" min="0" max="100" step="0.01"
 class="od-input w-24 bg-gray-100 dark:bg-gray-800 cursor-not-allowed">
 </div>
 <div>
 @if($enrollment->has_recorded_marks)
 <label class="od-form-label">Grade</label>
 <input type="text" value="{{ $enrollment->final_grade !== null ? $enrollment->final_grade.'%' : 'Not marked' }}" readonly title="Worked out from the marks in EduTrack: the course mark sheet, or marked quizzes and assignments"
 class="od-input w-24 bg-gray-100 dark:bg-gray-800 cursor-not-allowed">
 <span class="block text-xs text-gray-500 mt-1">From marked work</span>
 @else
 <label class="od-form-label" for="final-grade-{{ $enrollment->id }}">Grade %</label>
 <input type="number" id="final-grade-{{ $enrollment->id }}" name="final_grade" value="{{ $enrollment->final_grade }}" min="0" max="100" step="0.01" inputmode="decimal" placeholder="e.g. 75"
 class="od-input w-24">
 @endif
 </div>
 <div>
 <label class="od-form-label" for="certificate-date-{{ $enrollment->id }}">Certificate date</label>
 <input type="date" id="certificate-date-{{ $enrollment->id }}" name="certificate_date"
 value="{{ ($enrollment->certificate_date ?? $enrollment->certificate?->issued_date)?->toDateString() }}"
 title="The date printed on the certificate, e.g. the graduation day" class="od-input">
 <span class="block text-xs text-gray-500 mt-1">Printed on the certificate</span>
 </div>
 <label class="flex items-center text-sm text-gray-700 dark:text-gray-300 pb-2">
 <input type="checkbox" name="certificate_blocked" value="1" {{ $enrollment->certificate_blocked ?'checked' :'' }}
 class="w-4 h-4 text-primary-600 mr-2 accent-primary-600">
 Block Certificate
 </label>
 <button type="submit" class="od-btn od-btn-primary od-btn-sm">Save</button>
 <button type="button" onclick="toggleEditEnrollment({{ $enrollment->id }})" class="od-btn od-btn-secondary od-btn-sm">Cancel</button>
 </form>
 </td>
 </tr>
 @empty
 <tr>
 <td colspan="6" class="od-empty-sm">No enrollments found.</td>
 </tr>
 @endforelse
 </tbody>
 </table>
 </div>
 </div>

 <div class="mt-4">
 {{ $enrollments->links() }}
 </div>
</div>

<script>
function toggleEditEnrollment(id) {
 document.getElementById('edit-enrollment-' + id).classList.toggle('hidden');
}

document.querySelectorAll('.funding-source-select').forEach(function(select) {
    select.addEventListener('change', function() {
        const id = this.dataset.enrollment;
        const wrapper = document.getElementById('cdf-constituency-' + id);
        if (this.value === 'cdf') {
            wrapper.classList.remove('hidden');
        } else {
            wrapper.classList.add('hidden');
        }
    });
});
</script>
@endsection

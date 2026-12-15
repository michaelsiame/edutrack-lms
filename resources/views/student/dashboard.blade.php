@extends('layouts.dashboard')

@section('title','Student Dashboard - Edutrack LMS')
@section('page_title','My Learning')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/student-design.css') }}?v={{ filemtime(public_path('assets/css/student-design.css')) }}">
<style>
    .ot-welcome-overlay {
        position: fixed; inset: 0; z-index: 200;
        background: rgba(10, 22, 40, 0.55);
        display: none; align-items: center; justify-content: center;
        padding: 16px; overflow-y: auto;
    }
    .ot-welcome-card {
        background: var(--od-surface, #fff); border: 1px solid var(--od-border);
        border-radius: 16px; max-width: 520px; width: 100%;
        padding: 28px; position: relative;
        box-shadow: 0 20px 50px rgba(10,22,40,0.25);
        animation: otWelcomeIn .22s ease;
    }
    @keyframes otWelcomeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    .ot-welcome-close {
        position: absolute; top: 12px; right: 14px; border: none; background: none;
        font-size: 26px; line-height: 1; color: var(--od-muted); cursor: pointer;
    }
    .ot-welcome-steps { display: flex; flex-direction: column; gap: 14px; }
    .ot-welcome-step { display: flex; align-items: flex-start; gap: 12px; }
    .ot-welcome-ico {
        flex-shrink: 0; width: 38px; height: 38px; border-radius: 10px;
        display: inline-flex; align-items: center; justify-content: center;
        background: var(--od-navy-soft); color: var(--od-navy); font-size: 15px;
    }
    .ot-welcome-step h4 { margin: 0 0 2px; font-size: 14px; font-weight: 600; color: var(--od-fg); }
    .ot-welcome-step p { margin: 0; font-size: 13px; color: var(--od-muted); line-height: 1.5; }
</style>
@endpush

@section('content')
{{-- First-login welcome modal — shows once per browser, explains how the LMS works --}}
<div id="welcomeModal" class="ot-welcome-overlay" role="dialog" aria-modal="true" aria-labelledby="welcomeTitle" onclick="if(event.target===this)closeWelcome()">
    <div class="ot-welcome-card">
        <button type="button" class="ot-welcome-close" aria-label="Close" onclick="closeWelcome()">&times;</button>
        <p class="od-eyebrow" style="margin:0 0 6px;">WELCOME TO EDUTRACK</p>
        <h2 id="welcomeTitle" class="od-h2" style="margin:0 0 6px;">Hello {{ auth()->user()->first_name ?? 'there' }}!</h2>
        <p class="od-meta" style="margin:0 0 20px;">How your course works, in four steps:</p>
        <div class="ot-welcome-steps">
            <div class="ot-welcome-step">
                <span class="ot-welcome-ico"><i class="fas fa-id-card"></i></span>
                <div><h4>1. Pay your K150 registration fee</h4><p>This activates your student account and gives you a student number.</p></div>
            </div>
            <div class="ot-welcome-step">
                <span class="ot-welcome-ico"><i class="fas fa-book-open"></i></span>
                <div><h4>2. Enrol &amp; pay a 30% deposit</h4><p>Browse our courses, enrol, and pay at least 30% to unlock all your lessons.</p></div>
            </div>
            <div class="ot-welcome-step">
                <span class="ot-welcome-ico"><i class="fas fa-graduation-cap"></i></span>
                <div><h4>3. Learn at your own pace</h4><p>Read the notes and diagrams, then take quizzes and submit assignments.</p></div>
            </div>
            <div class="ot-welcome-step">
                <span class="ot-welcome-ico"><i class="fas fa-certificate"></i></span>
                <div><h4>4. Earn your certificate</h4><p>Complete the course and clear your balance to download your certificate.</p></div>
            </div>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px;">
            <a href="{{ route('courses.index') }}" class="od-btn od-btn-primary">Browse courses</a>
            <button type="button" class="od-btn od-btn-ghost" onclick="closeWelcome()">Got it, thanks</button>
        </div>
    </div>
</div>

<div class="od-page min-h-full">
    <!-- Topbar -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <p class="od-eyebrow">STUDENT PORTAL</p>
            <h1 class="od-h1">Welcome back, {{ auth()->user()->first_name ?? 'Student' }}</h1>
        </div>
        <div class="flex items-center gap-3">
            @if(Route::has('student.notifications'))
            <a href="{{ route('student.notifications') }}" class="od-btn od-btn-ghost od-btn-sm" title="Notifications">
                <i class="fas fa-bell"></i>
            </a>
            @endif
        </div>
    </div>

    {{-- Getting-started strip — shown until the student has paid the registration fee and enrolled --}}
    @if(!$hasRegistrationFee || !$hasEnrolment)
        <div class="od-card mb-8" style="border: 1px solid color-mix(in oklch, var(--od-accent) 35%, transparent); background: color-mix(in oklch, var(--od-accent) 5%, transparent);">
            <p class="od-eyebrow" style="margin:0 0 10px;">Getting started</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                {{-- Step 1: registration fee --}}
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center justify-center rounded-full shrink-0" style="width:30px;height:30px;background:{{ $hasRegistrationFee ? 'var(--od-green-soft)' : 'var(--od-navy-soft)' }};color:{{ $hasRegistrationFee ? 'var(--od-green)' : 'var(--od-navy)' }};">
                        <i class="fas {{ $hasRegistrationFee ? 'fa-check' : 'fa-1' }}"></i>
                    </span>
                    <div class="text-sm">
                        <div class="font-medium" style="color:var(--od-fg);">Pay registration fee</div>
                        @if(!$hasRegistrationFee)
                            <a href="{{ route('registration-fee.show') }}" style="color:var(--od-navy);font-size:12px;">Pay K150 now →</a>
                        @else
                            <span class="od-meta" style="font-size:12px;">Done</span>
                        @endif
                    </div>
                </div>
                {{-- Step 2: enrol --}}
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center justify-center rounded-full shrink-0" style="width:30px;height:30px;background:{{ $hasEnrolment ? 'var(--od-green-soft)' : 'var(--od-navy-soft)' }};color:{{ $hasEnrolment ? 'var(--od-green)' : 'var(--od-navy)' }};">
                        <i class="fas {{ $hasEnrolment ? 'fa-check' : 'fa-2' }}"></i>
                    </span>
                    <div class="text-sm">
                        <div class="font-medium" style="color:var(--od-fg);">Enrol in a course</div>
                        @if(!$hasEnrolment)
                            <a href="{{ route('courses.index') }}" style="color:var(--od-navy);font-size:12px;">Browse courses →</a>
                        @else
                            <span class="od-meta" style="font-size:12px;">Done</span>
                        @endif
                    </div>
                </div>
                {{-- Step 3: start learning --}}
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center justify-center rounded-full shrink-0" style="width:30px;height:30px;background:var(--od-navy-soft);color:var(--od-navy);">
                        <i class="fas fa-3"></i>
                    </span>
                    <div class="text-sm">
                        <div class="font-medium" style="color:var(--od-fg);">Start learning</div>
                        @if($hasEnrolment && $firstCourse)
                            <a href="{{ route('enrollments.show', $firstCourse) }}" style="color:var(--od-navy);font-size:12px;">Open {{ \Illuminate\Support\Str::limit($firstCourse->title, 22) }} →</a>
                        @else
                            <span class="od-meta" style="font-size:12px;">After you enrol</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($hasEnrolment)
    <!-- Quick Actions -->
    <div class="mb-8">
        <p class="od-eyebrow mb-3">QUICK ACTIONS</p>
        <div class="flex flex-wrap gap-3">
            @if($enrollmentsWithBalance->isNotEmpty() && $enrollmentsWithBalance->first()->course)
                <a href="{{ route('checkout.show', $enrollmentsWithBalance->first()->course) }}" class="od-btn od-btn-success od-btn-sm"><i class="fas fa-coins mr-1.5"></i> Pay Balance</a>
            @endif
            @if($firstCourse)
                <a href="{{ route('enrollments.show', $firstCourse) }}" class="od-btn od-btn-primary od-btn-sm"><i class="fas fa-book-open mr-1.5"></i> Continue Learning</a>
            @endif
            <a href="{{ route('student.payments') }}" class="od-btn od-btn-ghost od-btn-sm"><i class="fas fa-receipt mr-1.5"></i> Payments</a>
        </div>
    </div>
    @endif

    <!-- Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8 stagger-children">
        <div class="od-stat-card">
            <div>
                <div class="od-stat-value od-num">{{ $enrollments->count() }}</div>
                <div class="od-stat-label">Enrolled courses</div>
            </div>
            <div class="od-stat-icon" style="background: var(--od-navy-soft); color: var(--od-navy);">
                <i class="fas fa-book-open text-sm"></i>
            </div>
        </div>
        <div class="od-stat-card">
            <div>
                <div class="od-stat-value od-num">{{ $enrollments->where('progress', 100)->count() }}</div>
                <div class="od-stat-label">Completed</div>
            </div>
            <div class="od-stat-icon" style="background: var(--od-green-soft); color: var(--od-green);">
                <i class="fas fa-check-circle text-sm"></i>
            </div>
        </div>
        <div class="od-stat-card">
            <div>
                <div class="od-stat-value od-num">{{ $enrollments->where('progress', '<', 100)->where('enrollment_status', '!=', 'Dropped')->count() }}</div>
                <div class="od-stat-label">In progress</div>
            </div>
            <div class="od-stat-icon" style="background: var(--od-accent-soft); color: var(--od-accent);">
                <i class="fas fa-chart-line text-sm"></i>
            </div>
        </div>
        <div class="od-stat-card">
            <div>
                <div class="od-stat-value od-num">{{ $certificates->count() }}</div>
                <div class="od-stat-label">Certificates</div>
            </div>
            <div class="od-stat-icon" style="background: var(--od-navy-soft); color: var(--od-navy);">
                <i class="fas fa-certificate text-sm"></i>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Current Courses -->
        <div class="od-card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="od-h3">Current courses</h3>
                <a href="{{ route('enrollments.index') }}" class="od-btn od-btn-ghost od-btn-sm">View all</a>
            </div>
            <div>
                @forelse($enrollments->where('progress', '<', 100)->where('enrollment_status', '!=', 'Dropped')->take(5) as $enrollment)
                    @php
                        $course = $enrollment->course;
                        $lastLesson = $enrollment->resumeLesson();
                        $progressColor = $enrollment->progress >= 75 ? 'green' : ($enrollment->progress >= 40 ? 'navy' : 'accent');
                    @endphp
                    <div class="od-course-row">
                        <div class="od-course-thumb">
                            @if($course?->thumbnail_image_url)
                                <img src="{{ $course->thumbnail_image_url }}" alt="" />
                            @else
                                <i class="fas fa-book text-sm" style="color: var(--od-muted);"></i>
                            @endif
                        </div>
                        <div class="od-course-info">
                            <h4>{{ $course?->title ?? 'Unknown Course' }}</h4>
                            <p>
                                @if($enrollment->intake && !$enrollment->intake->is_default)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-primary-100 text-primary-700 mr-1">{{ $enrollment->intake->name }}</span>
                                @endif
                                @if($lastLesson)
                                    Next: {{ $lastLesson->title }}
                                @else
                                    {{ $course?->modules?->count() ?? 0 }} modules
                                @endif
                            </p>
                            @if($enrollment->intake?->learning_deadline)
                                @php
                                    $daysLeft = now()->diffInDays($enrollment->intake->learning_deadline, false);
                                @endphp
                                <p class="text-xs {{ $daysLeft <= 7 ? 'text-danger-600' : 'text-gray-500' }}">
                                    <i class="fas fa-clock mr-1"></i>
                                    @if($daysLeft > 0)
                                        {{ $daysLeft }} days left to complete
                                    @elseif($daysLeft === 0)
                                        Deadline today
                                    @else
                                        Deadline passed
                                    @endif
                                </p>
                            @endif
                        </div>
                        <div class="od-course-progress">
                            <span class="od-num">{{ round($enrollment->progress) }}% complete</span>
                            <div class="od-progress-track">
                                <div class="od-progress-fill {{ $progressColor }}" style="width: {{ $enrollment->progress }}%;"></div>
                            </div>
                        </div>
                        <div class="od-course-action">
                            @if($lastLesson)
                                <a href="{{ route('student.learning.show', [$course, $lastLesson]) }}" class="od-btn od-btn-primary od-btn-sm">
                                    Continue
                                </a>
                            @else
                                <a href="{{ route('enrollments.show', $course) }}" class="od-btn od-btn-primary od-btn-sm">
                                    Open
                                </a>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="od-empty">
                        <div class="od-empty-icon">
                            <i class="fas fa-book-open text-xl"></i>
                        </div>
                        <h4>No courses yet</h4>
                        <p>Enrol in a course to start learning.</p>
                        <a href="{{ route('courses.index') }}" class="od-btn od-btn-primary">Browse Courses</a>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Upcoming & Deadlines -->
        <div class="od-card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="od-h3">Upcoming deadlines</h3>
                @if(Route::has('student.schedule'))
                    <a href="{{ route('student.schedule') }}" class="od-btn od-btn-ghost od-btn-sm">Calendar</a>
                @endif
            </div>
            @php
                $deadlines = [];
                foreach ($enrollments as $enrollment) {
                    $course = $enrollment->course;
                    if (!$course) continue;
                    foreach ($course->assignments ?? [] as $assignment) {
                        if ($assignment->due_date && $assignment->due_date->isFuture()) {
                            $deadlines[] = [
                                'title' => $assignment->title,
                                'course' => $course->title,
                                'due' => $assignment->due_date,
                                'type' => 'assignment',
                            ];
                        }
                    }
                }
                usort($deadlines, fn($a, $b) => $a['due']->timestamp <=> $b['due']->timestamp);
                $deadlines = array_slice($deadlines, 0, 5);
            @endphp
            @if(count($deadlines) > 0)
                <table class="od-table">
                    <thead>
                        <tr><th>Task</th><th>Course</th><th class="num-col">Due</th></tr>
                    </thead>
                    <tbody>
                        @foreach($deadlines as $task)
                            @php
                                $daysUntil = now()->diffInDays($task['due'], false);
                                $badgeClass = $daysUntil <= 2 ? 'od-badge-warn' : 'od-badge-info';
                                $badgeText = $daysUntil <= 0 ? 'Today' : ($daysUntil == 1 ? '1 day' : $daysUntil . ' days');
                            @endphp
                            <tr>
                                <td><strong>{{ $task['title'] }}</strong></td>
                                <td>{{ $task['course'] }}</td>
                                <td class="num-col"><span class="od-badge {{ $badgeClass }}">{{ $badgeText }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="od-empty" style="padding: 32px 0;">
                    <p class="od-meta">No upcoming deadlines. You're all caught up!</p>
                </div>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mt-6">
        <!-- Recent Certificates -->
        <div class="od-card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="od-h3">Recent certificates</h3>
                <a href="{{ route('student.certificates') }}" class="od-btn od-btn-ghost od-btn-sm">All certificates</a>
            </div>
            <div>
                @forelse($certificates->take(4) as $certificate)
                    <div class="od-course-row">
                        <div class="od-course-thumb" style="background: var(--od-green-soft);">
                            <i class="fas fa-award text-sm" style="color: var(--od-green);"></i>
                        </div>
                        <div class="od-course-info">
                            <h4>{{ $certificate->course?->title ?? 'Unknown Course' }}</h4>
                            <p>Issued {{ $certificate->issued_date?->format('d M Y') ?? 'N/A' }} · TEVETA Certificate</p>
                        </div>
                        <div class="od-course-action flex gap-2">
                            <a href="{{ route('certificates.preview', $certificate) }}" target="_blank" class="od-btn od-btn-ghost od-btn-sm">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('certificates.download', $certificate) }}" target="_blank" class="od-btn od-btn-secondary od-btn-sm">
                                Download
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="od-empty" style="padding: 32px 0;">
                        <p class="od-meta">Complete a course to earn your first certificate.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Payment Summary -->
        <div class="od-card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="od-h3">Payment summary</h3>
                <a href="{{ route('student.payments') }}" class="od-btn od-btn-ghost od-btn-sm">History</a>
            </div>
            <div class="grid grid-cols-2 gap-3 mb-4">
                <div style="padding: 12px; background: var(--od-fg-soft); border-radius: 10px;">
                    <div class="od-meta" style="margin-bottom: 4px;">Total paid</div>
                    <div class="od-num" style="font-size: 20px; font-weight: 600; color: var(--od-fg);">{{ kwacha($totalPaid) }}</div>
                </div>
                <div style="padding: 12px; background: var(--od-fg-soft); border-radius: 10px;">
                    <div class="od-meta" style="margin-bottom: 4px;">Balance due</div>
                    <div class="od-num" style="font-size: 20px; font-weight: 600; color: var(--od-fg);">{{ kwacha($balanceDue) }}</div>
                </div>
            </div>
            @if($enrollmentsWithBalance->count() > 0)
                <div class="mb-4">
                    <p class="od-meta" style="margin: 0 0 8px;">Outstanding balances</p>
                    <div class="space-y-2">
                        @foreach($enrollmentsWithBalance->take(3) as $enrollment)
                            @php $course = $enrollment->course; @endphp
                            <div class="flex items-center justify-between p-3 rounded-lg" style="background: var(--od-fg-soft);">
                                <div class="min-w-0 flex-1 mr-3">
                                    <p class="font-medium text-sm truncate" style="color: var(--od-fg);">{{ $course?->title ?? 'Unknown Course' }}</p>
                                    <p class="text-xs" style="color: var(--od-muted);">Balance {{ kwacha($enrollment->balanceDue()) }}</p>
                                </div>
                                @if($course)
                                    <a href="{{ route('checkout.show', $course) }}" class="od-btn od-btn-primary od-btn-sm flex-shrink-0">
                                        Pay balance
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($payments->count() > 0)
                <table class="od-table">
                    <thead>
                        <tr><th>Date</th><th>Course</th><th class="num-col">Amount</th></tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td>{{ $payment->created_at?->format('d M Y') ?? 'N/A' }}</td>
                                <td>{{ $payment->course?->title ?? 'N/A' }}</td>
                                <td class="num-col">{{ kwacha($payment->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="od-empty" style="padding: 16px 0;">
                    <p class="od-meta">No payments recorded yet.</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Completed Courses (if any) -->
    @php
        $completed = $enrollments->where('progress', 100);
        $reviewedEnrollmentIds = \App\Models\Testimonial::where('user_id', auth()->id())->pluck('enrollment_id')->toArray();
    @endphp
    @if($completed->count() > 0)
    <div class="mt-6">
        <div class="od-card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="od-h3">Completed courses</h3>
                <a href="{{ route('student.progress') }}" class="od-btn od-btn-ghost od-btn-sm">View progress</a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($completed->take(3) as $enrollment)
                    @php
                        $course = $enrollment->course;
                        $hasReviewed = in_array($enrollment->id, $reviewedEnrollmentIds);
                    @endphp
                    @if($course)
                    <div class="relative flex items-center gap-4 p-4 rounded-xl" style="background: var(--od-green-soft); border: 1px solid color-mix(in oklch, var(--od-green) 20%, transparent);">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0" style="background: var(--od-green-soft);">
                            <i class="fas fa-check text-sm" style="color: var(--od-green);"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-sm truncate" style="color: var(--od-fg);">{{ $course->title }}</p>
                            <p class="text-xs" style="color: var(--od-muted);">Completed {{ $enrollment->completion_date?->diffForHumans() ?? 'recently' }}</p>
                        </div>
                        @if(!$hasReviewed)
                        <a href="{{ route('student.testimonials.create', $enrollment) }}" class="od-btn od-btn-primary od-btn-sm flex-shrink-0" title="Write a review">
                            <i class="fas fa-star mr-1"></i> Review
                        </a>
                        @else
                        <span class="od-badge od-badge-success flex-shrink-0">
                            <i class="fas fa-check mr-1"></i> Reviewed
                        </span>
                        @endif
                    </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    function closeWelcome() {
        try { localStorage.setItem('edutrack-welcomed', '1'); } catch (e) {}
        var m = document.getElementById('welcomeModal');
        if (m) m.style.display = 'none';
    }
    (function () {
        try {
            if (!localStorage.getItem('edutrack-welcomed')) {
                var m = document.getElementById('welcomeModal');
                if (m) m.style.display = 'flex';
            }
        } catch (e) {}
    })();
</script>
@endpush

@extends('emails.layout')

@section('title', 'Enrollment Confirmed')
@section('subtitle', 'You\'re all set to learn')

@section('content')
<p>Hi {{ $name ?? 'there' }},</p>
<p>You are now enrolled in <strong>{{ $course ?? 'your course' }}</strong>. We look forward to teaching you.</p>

<div class="card card-success">
    <strong>What happens next?</strong><br>
    Access your course materials, join live sessions, and track your progress from your student dashboard.
</div>

<div class="center" style="margin: 28px 0;">
    <a href="{{ $course_url ?? url('/student/dashboard') }}" class="btn btn-success">Start Learning</a>
</div>

<p class="small">Need help getting started? Contact our support team at {{ config('edutrack.email') }} or {{ config('edutrack.phone') }}.</p>
@endsection

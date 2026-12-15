@extends('layouts.dashboard')

@section('title','Registered - Admin')
@section('page_title','Registered')

@section('content')
<div class="max-w-3xl space-y-5">
    <section class="od-card p-5">
        <p class="text-sm text-gray-500 dark:text-gray-400">Done</p>
        <h2 class="text-xl font-semibold text-gray-900 dark:text-white mt-1">{{ $user->full_name }} is enrolled in {{ $enrollment->course?->title }}</h2>
        <dl class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
            <div><dt class="text-gray-500 dark:text-gray-400">Course fee</dt><dd class="font-semibold text-gray-900 dark:text-white">K{{ number_format($enrollment->effectivePrice(), 2) }}</dd></div>
            <div><dt class="text-gray-500 dark:text-gray-400">Paid</dt><dd class="font-semibold text-gray-900 dark:text-white">K{{ number_format((float) $enrollment->amount_paid, 2) }}</dd></div>
            <div><dt class="text-gray-500 dark:text-gray-400">Discount</dt><dd class="font-semibold text-gray-900 dark:text-white">K{{ number_format($enrollment->totalDiscounts(), 2) }}</dd></div>
            <div><dt class="text-gray-500 dark:text-gray-400">Still to pay</dt><dd class="font-semibold text-gray-900 dark:text-white">K{{ number_format($enrollment->balanceDue(), 2) }}</dd></div>
        </dl>
    </section>

    @if($password)
        <section class="od-card p-5" style="border:2px solid var(--od-navy);">
            <h3 class="font-semibold text-gray-900 dark:text-white">Tell the student, or write it down for them</h3>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Go to <strong>edutrackzambia.com</strong>, press Sign in, and type:</p>
            <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="rounded-lg bg-gray-50 dark:bg-gray-800 p-3"><dt class="text-xs text-gray-500 dark:text-gray-400">Phone number</dt><dd class="text-lg font-semibold text-gray-900 dark:text-white">{{ \App\Support\Phone::display($user->phone_key) }}</dd></div>
                <div class="rounded-lg bg-gray-50 dark:bg-gray-800 p-3"><dt class="text-xs text-gray-500 dark:text-gray-400">Password</dt><dd class="text-lg font-semibold text-gray-900 dark:text-white" style="font-family:ui-monospace,monospace;">{{ $password }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">This password is shown once. They can change it after signing in.</p>
        </section>
    @endif

    <section class="od-card p-5">
        <h3 class="font-semibold text-gray-900 dark:text-white">Print</h3>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach($payments as $p)
                <a href="{{ route('admin.payments.receipt', $p) }}" target="_blank" class="od-btn od-btn-secondary" style="min-height:44px;" data-no-feedback>
                    Receipt: {{ $p->payment_type === 'registration' ? 'registration fee' : 'course fee' }} K{{ number_format((float) $p->amount, 2) }}
                </a>
            @endforeach
            <a href="{{ route('admin.enrollments.acceptance-letter', $enrollment) }}" target="_blank" class="od-btn od-btn-secondary" style="min-height:44px;" data-no-feedback>Acceptance letter</a>
        </div>
    </section>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.desk.create') }}" class="od-btn od-btn-primary" style="min-height:44px;">Register another student</a>
        <a href="{{ route('admin.enrollments.index') }}" class="od-btn od-btn-secondary" style="min-height:44px;">Enrolments</a>
    </div>
</div>
@endsection

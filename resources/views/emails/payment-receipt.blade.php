@extends('emails.layout')

@section('title', 'Payment Receipt')
@section('subtitle', 'Thank you for your payment')

@section('content')
<p>Hi {{ $name ?? 'there' }},</p>
<p>We have received your payment for <strong>{{ $course ?? 'your course' }}</strong>. Here are your receipt details:</p>

<table class="meta">
    <tr>
        <td>Amount Paid</td>
        <td>ZMW {{ $amount ?? '0.00' }}</td>
    </tr>
    <tr>
        <td>Course</td>
        <td>{{ $course ?? 'N/A' }}</td>
    </tr>
    <tr>
        <td>Date</td>
        <td>{{ $date ?? now()->format('F d, Y') }}</td>
    </tr>
    @php $st = $status ?? 'Completed'; $stColor = strtolower($st) === 'completed' ? '#059669' : (strtolower($st) === 'pending' ? '#d97706' : '#dc2626'); @endphp
    <tr>
        <td>Status</td>
        <td style="color: {{ $stColor }};">{{ $st }}</td>
    </tr>
    @if(isset($balance) && $balance > 0)
    <tr>
        <td>Balance still to pay</td>
        <td>ZMW {{ number_format($balance, 2) }}</td>
    </tr>
    @endif
</table>

@if(isset($balance) && $balance > 0)
<div class="card">
    Thank you. You still have ZMW {{ number_format($balance, 2) }} to pay on this course. Your dashboard shows what is paid and what is left.
</div>
@elseif(isset($balance))
<div class="card card-success">
    Your course fees are now paid in full. You can open all course content, quizzes, assignments and live sessions.
</div>
@endif

<div class="center" style="margin: 28px 0;">
    <a href="{{ url('/student/dashboard') }}" class="btn btn-success">Go to Dashboard</a>
</div>

<p class="small">If you have any questions about this payment, reply to this email with your receipt details.</p>
@endsection

@extends('emails.layout')

@section('title', 'Your exams start tomorrow')
@section('subtitle', 'Monday 14 December at 18:00')

@section('content')
<p>Hello {{ $user->first_name ?? 'there' }},</p>
<p>Your exams are on the college website. Each one opens at <strong>18:00</strong> on its day:</p>

<table style="width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 15px;">
    @foreach($exams as $exam)
    <tr>
        <td style="padding: 8px 10px; border-bottom: 1px solid #e5e7eb; white-space: nowrap;"><strong>{{ $exam->available_from->format('D j M') }}</strong></td>
        <td style="padding: 8px 10px; border-bottom: 1px solid #e5e7eb;">{{ $exam->title }}</td>
    </tr>
    @endforeach
</table>

<ul style="padding-left: 20px; margin: 0 0 16px;">
    <li>You have 90 minutes from when you start, and you can submit once. Each exam closes at 23:59 on its day.</li>
    <li>You can use a phone or a computer. Make sure you have enough data or a good connection.</li>
    <li>Stay on the exam page until you submit. If you switch to another app or tab, you get a warning. After 3 warnings, the next time you leave, your answers are submitted.</li>
</ul>

<div class="card">
    <strong>Please sign in today</strong> to check that your account works.<br>
    Your sign-in email: <strong>{{ $user->email }}</strong>
</div>

<div class="center" style="margin: 24px 0;">
    <a href="{{ url('/login') }}" class="btn">Sign in</a>
</div>

<p>Forgot your password? Go to <a href="{{ url('/forgot-password') }}">{{ url('/forgot-password') }}</a>, type your email, and we will send you a link to set a new one.</p>
<p>If you still cannot sign in, call or WhatsApp <strong>+260 97 953 6820</strong> for help.</p>
<p>Good luck.<br>{{ config('edutrack.name') }}</p>
@endsection

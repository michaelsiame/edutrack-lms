@extends('layouts.app')

@section('title','Forgot Password - Edutrack LMS')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/student-design.css') }}?v={{ filemtime(public_path('assets/css/student-design.css')) }}">
@endpush

@section('content')
<div class="od-auth-page">
 <div class="mx-auto w-full max-w-md">
 {{-- Logo / Header --}}
 <div class="text-center mb-6">
 <a href="{{ url('/') }}" class="inline-block mb-4">
 <img src="{{ asset('assets/images/logo.png') }}" alt="Edutrack Logo" class="h-16 w-auto mx-auto">
 </a>
 <h2 class="od-h2">Reset your password</h2>
 <p class="mt-2 text-sm od-meta">
 Type your email or phone number. We email you a link to set a new password.
 </p>
 <p class="mt-1 text-sm od-meta">
 Joined with Google? Use this to set a password, then you can sign in with your email too.
 </p>
 </div>

 {{-- Card --}}
 <div class="od-auth-card">
 {{-- Stays on the page: a toast vanished before people read where the link went. --}}
 @if(session('reset_sent'))
 <div role="status" class="mb-5 rounded-lg p-3 text-sm" style="background: #eaf6ee; border: 1px solid #a7d7b5; color: #1d5a2e;">
 <i class="fas fa-check-circle mr-1"></i> {{ session('reset_sent') }}
 </div>
 @endif
 @if(session('reset_error'))
 <div role="alert" class="mb-5 rounded-lg p-3 text-sm" style="background: #fdecec; border: 1px solid #f3b4b4; color: #8a1c1c;">
 <i class="fas fa-exclamation-circle mr-1"></i> {{ session('reset_error') }}
 </div>
 @endif
 <form class="space-y-5" action="{{ route('password.email') }}" method="POST">
 @csrf

 <div>
 <label for="email" class="od-form-label">Email or phone number</label>
 <div class="relative">
 <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
 <i class="fas fa-envelope text-sm" style="color: var(--od-muted);"></i>
 </div>
 <input id="email" name="email" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false"
 class="od-input od-input-icon"
 placeholder="name@gmail.com or 0977 123 456"
 value="{{ old('email') }}">
 </div>
 @error('email')
 <p class="mt-1.5 text-sm" style="color: var(--od-danger);">{{ $message }}</p>
 @enderror
 </div>

 <button type="submit" class="od-btn od-btn-primary w-full od-btn-lg">
 <i class="fas fa-paper-plane mr-2"></i>
 Send Reset Link
 </button>
 </form>

 <div class="mt-6 text-center">
 <a href="{{ route('login') }}" class="text-sm font-medium" style="color: var(--od-navy);">
 <i class="fas fa-arrow-left mr-1"></i>
 Back to login
 </a>
 </div>
 </div>
 </div>
</div>
@endsection

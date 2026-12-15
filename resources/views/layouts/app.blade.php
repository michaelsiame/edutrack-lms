<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'Edutrack Computer Training College'))</title>

    <!-- Meta Tags -->
    <meta name="description" content="@yield('meta_description', 'Computer courses with certificates at Edutrack Computer Training College in Kalomo, Zambia. Learn in class or online and pay in parts.')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="keywords" content="computer training, Zambia, courses, certification, web development, digital marketing, Kalomo">
    <meta name="author" content="Edutrack Computer Training College">

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:description" content="@yield('meta_description', 'Computer courses with certificates at Edutrack Computer Training College in Kalomo, Zambia.')">
    <meta property="og:image" content="@yield('og_image', asset('assets/images/logo.png'))">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('assets/images/logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/images/logo.png') }}">

    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/tailwind.css') }}?v={{ @filemtime(public_path('assets/css/tailwind.css')) }}">

    <!-- Font Awesome (local for reliability) -->
    <link rel="stylesheet" href="{{ asset('assets/fontawesome/css/all.min.css') }}">

    <!-- Self-hosted Inter font (no external CDN dependency) -->
    <link rel="stylesheet" href="{{ asset('assets/css/inter-font.css') }}">

    <!-- Design Tokens + Open Design Components -->
    <link rel="stylesheet" href="{{ asset('assets/css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/student-design.css') }}?v={{ filemtime(public_path('assets/css/student-design.css')) }}">

    <link rel="stylesheet" href="{{ asset('assets/css/whatsapp-button.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/ui-fixes.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/polish.css') }}?v={{ filemtime(public_path('assets/css/polish.css')) }}">

    <!-- Custom Styles -->
    <style>
    :root {
        --primary-color: var(--od-navy);
        --secondary-color: var(--od-accent);
        --primary-dark: var(--od-navy-hover);
        --secondary-dark: var(--od-accent-hover);
    }
    body {
        font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    .btn-primary {
        background-color: var(--od-navy);
        color: white;
        transition: all 0.3s ease;
    }
    .btn-primary:hover {
        background-color: var(--od-navy-hover);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px color-mix(in oklch, var(--od-navy), transparent 60%);
    }
    .btn-secondary {
        background-color: var(--od-accent);
        color: var(--od-fg);
        transition: all 0.3s ease;
    }
    .btn-secondary:hover {
        background-color: var(--od-accent-hover);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px color-mix(in oklch, var(--od-accent), transparent 60%);
    }
    .nav-link {
        position: relative;
        transition: color 0.3s ease;
    }
    .nav-link::after {
        content: '';
        position: absolute;
        bottom: -2px;
        left: 0;
        width: 0;
        height: 2px;
        background-color: var(--od-accent);
        transition: width 0.3s ease;
    }
    .nav-link:hover::after,
    .nav-link.active::after {
        width: 100%;
    }
    .card-hover {
        transition: all 0.3s ease;
    }
    .card-hover:hover {
        transform: translateY(-8px);
        box-shadow: 0 12px 24px rgba(0, 0, 0, 0.15);
    }
    .line-clamp-2 {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .line-clamp-3 {
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .animate-slide-up {
        opacity: 1;
        transform: translateY(0);
        transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1);
    }
    /* Enhanced animation when JS is available */
    html.js-enabled .animate-slide-up {
        opacity: 0;
        transform: translateY(30px);
    }
    html.js-enabled .animate-slide-up.animated {
        opacity: 1;
        transform: translateY(0);
    }
    .animate-fade-in {
        opacity: 1;
        animation: none;
    }
    html.js-enabled .animate-fade-in {
        opacity: 0;
        animation: fadeIn 1s ease-out forwards;
    }
    @keyframes fadeIn { to { opacity: 1; } }
    [x-cloak] { display: none !important; }
    </style>

    @stack('styles')
    <script>document.documentElement.classList.add('js-enabled');</script>
    <script src="{{ asset('js/password-toggle.js') }}?v=1" defer></script>
</head>
<body class="site-wide" style="background: var(--od-bg);">

    <!-- Top Bar -->
    <div style="background: var(--od-fg); color: white;" class="py-2">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col sm:flex-row justify-between items-center text-xs sm:text-sm gap-2 sm:gap-0">
                <div class="flex flex-wrap items-center justify-center sm:justify-start gap-x-4 gap-y-1">
                    @php
                    $sitePhone = \App\Models\SystemSetting::get('site_phone');
                    @endphp
                    @if($sitePhone)
                    <span class="hidden md:flex items-center">
                        <i class="fas fa-phone mr-1"></i>
                        {{ $sitePhone }}
                    </span>
                    @endif
                </div>
                <div class="flex items-center gap-3 sm:gap-4">
                    @php $topBarEmail = \App\Models\SystemSetting::get('site_email'); @endphp
                    @if($topBarEmail)
                    <span class="hidden sm:flex items-center">
                        <i class="fas fa-envelope mr-1"></i>
                        {{ $topBarEmail }}
                    </span>
                    @endif
                    <div class="flex items-center">
                        <a href="#" aria-label="Facebook" class="transition inline-flex items-center justify-center" style="color: white; width: 36px; height: 36px;" onmouseover="this.style.color='var(--od-accent)'" onmouseout="this.style.color='white'"><i class="fab fa-facebook"></i></a>
                        <a href="#" aria-label="Twitter" class="transition inline-flex items-center justify-center" style="color: white; width: 36px; height: 36px;" onmouseover="this.style.color='var(--od-accent)'" onmouseout="this.style.color='white'"><i class="fab fa-twitter"></i></a>
                        <a href="#" aria-label="LinkedIn" class="transition inline-flex items-center justify-center" style="color: white; width: 36px; height: 36px;" onmouseover="this.style.color='var(--od-accent)'" onmouseout="this.style.color='white'"><i class="fab fa-linkedin"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Navigation -->
    @include('layouts.navigation')

    <!-- Active Promotions Banner -->
    <x-promotion-banner />

    <!-- Flash Messages / Toast Notifications -->
    @php($infoToast = session('info') && ! View::hasSection('info_on_page'))
    @if(session('success') || session('error') || session('warning') || $infoToast)
    <div class="fixed top-4 right-4 z-[60] w-full max-w-sm space-y-2 px-4" x-data>
        @if(session('success'))
        <x-toast type="success" :message="session('success')" />
        @endif
        @if(session('error'))
        <x-toast type="error" :message="session('error')" />
        @endif
        @if(session('warning'))
        <x-toast type="warning" :message="session('warning')" />
        @endif
        @if($infoToast)
        <x-toast type="info" :message="session('info')" />
        @endif
    </div>
    @endif

    <!-- Main Content -->
    <main>
        @yield('content')
    </main>

    <!-- Footer -->
    @include('layouts.footer')

    <!-- Scroll to Top Button -->
    <button id="scrollToTop" class="fixed bottom-8 right-8 w-12 h-12 rounded-full shadow-lg transition-all duration-300 hidden z-40" style="background: var(--od-accent); color: white;" onmouseover="this.style.background='var(--od-accent-hover)'" onmouseout="this.style.background='var(--od-accent)'">
        <i class="fas fa-arrow-up"></i>
    </button>

    <!-- WhatsApp Floating Button -->
    <div class="whatsapp-float-container">
        <a href="https://chat.whatsapp.com/HkqCis0yejbJybxyTbsG2e?mode=wwt"
           target="_blank"
           rel="noopener noreferrer"
           class="whatsapp-button"
           aria-label="Join our WhatsApp Group">
            <div class="ripple"></div>
            <i class="fab fa-whatsapp"></i>
            <span class="notification-badge">New</span>
            <span class="whatsapp-tooltip">Join Our Community!</span>
        </a>
    </div>

    <!-- Scroll to Top Script -->
    <script>
    const scrollToTopBtn = document.getElementById('scrollToTop');
    window.addEventListener('scroll', () => {
        if (window.pageYOffset > 300) {
            scrollToTopBtn.classList.remove('hidden');
        } else {
            scrollToTopBtn.classList.add('hidden');
        }
    });
    scrollToTopBtn.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    // Scroll animations
    document.addEventListener('DOMContentLoaded', function() {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('animated');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.1 });
        document.querySelectorAll('.animate-slide-up, .animate-fade-in').forEach(el => observer.observe(el));
    });
    </script>

    <!-- Alpine.js (self-hosted for speed in Zambia) -->
    <script defer src="{{ asset('assets/js/alpine/collapse.min.js') }}"></script>
    <script defer src="{{ asset('assets/js/alpine/alpine.min.js') }}"></script>
    @auth
    <script src="{{ asset('assets/js/session-heartbeat.js') }}"></script>
    @endauth
    {{-- Loading bar, "Please wait" on send buttons, no double sends; signed-out pages too (sign-up was where people
         pressed twice). ?v= beats the 7-day CDN cache. --}}
    <script src="{{ asset('assets/js/feedback.js') }}?v={{ filemtime(public_path('assets/js/feedback.js')) }}"></script>
    @stack('scripts')
</body>
</html>

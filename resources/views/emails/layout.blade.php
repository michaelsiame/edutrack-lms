<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>@yield('title', config('edutrack.name'))</title>
    <style>
        body { margin: 0; padding: 0; background: #f4f1ea; color: #1f2937; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 16px; line-height: 1.6; -webkit-text-size-adjust: 100%; }
        a { color: #0b3a5f; }
        .wrap { width: 100%; background: #f4f1ea; padding: 24px 12px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 14px; overflow: hidden; border: 1px solid #e7e1d4; }
        .band { height: 6px; background: #0b3a5f; border-bottom: 3px solid #c9a44a; }
        .brand { padding: 22px 32px 18px; border-bottom: 1px solid #efe9dc; }
        .brand img { width: 44px; height: 44px; vertical-align: middle; }
        .brand-name { display: inline-block; vertical-align: middle; margin-left: 10px; }
        .brand-name strong { display: block; font-size: 16px; color: #0b3a5f; line-height: 1.25; }
        .brand-name span { display: block; font-size: 12px; color: #6b6457; letter-spacing: .04em; text-transform: uppercase; }
        .body { padding: 28px 32px 8px; }
        .body h1 { margin: 0 0 6px; font-size: 24px; line-height: 1.25; color: #111827; font-weight: 700; }
        .lead { margin: 0 0 22px; font-size: 16px; color: #6b6457; }
        .body p { margin: 0 0 14px; }
        .body ul { margin: 0 0 16px; padding-left: 20px; }
        .body li { margin-bottom: 6px; }
        .card { background: #f8f6f1; border: 1px solid #ece6d8; border-left: 4px solid #0b3a5f; padding: 16px 18px; margin: 20px 0; border-radius: 10px; }
        .card-success { border-left-color: #047857; background: #f0fdf4; border-color: #d1fae5; }
        .card-warning { border-left-color: #b45309; background: #fffbeb; border-color: #fde68a; }
        .btn { display: inline-block; padding: 14px 28px; background: #0b3a5f; color: #ffffff !important; text-decoration: none; border-radius: 10px; font-weight: 600; font-size: 16px; margin-top: 6px; }
        .btn-success { background: #047857; }
        .btn-warning { background: #b45309; }
        .divider { border: none; border-top: 1px solid #efe9dc; margin: 24px 0; }
        .small { font-size: 13px; color: #6b6457; }
        .center { text-align: center; }
        table.meta { width: 100%; border-collapse: collapse; margin: 16px 0; }
        table.meta td { padding: 10px 0; border-bottom: 1px solid #efe9dc; }
        table.meta td:last-child { text-align: right; font-weight: 600; }
        .footer { padding: 22px 32px 26px; font-size: 13px; color: #6b6457; background: #faf8f3; border-top: 1px solid #efe9dc; }
        .footer p { margin: 0 0 6px; }
        .footer a { color: #6b6457; }
        .made { margin-top: 12px !important; font-size: 12px; }
        @media only screen and (max-width: 480px) {
            .wrap { padding: 12px 6px; }
            .brand, .body, .footer { padding-left: 20px; padding-right: 20px; }
            .body h1 { font-size: 21px; }
            .btn { display: block; text-align: center; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <table role="presentation" class="container" width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; margin: 0 auto;">
        <tr><td class="band"></td></tr>
        <tr>
            <td class="brand">
                <img src="{{ asset('assets/images/logo.png') }}" alt="" width="44" height="44">
                <span class="brand-name"><strong>{{ config('edutrack.name') }}</strong><span>{{ config('edutrack.location') }}</span></span>
            </td>
        </tr>
        <tr>
            <td class="body">
                <h1>@yield('title', config('edutrack.name'))</h1>
                @hasSection('subtitle')<p class="lead">@yield('subtitle')</p>@endif
                @yield('content')
            </td>
        </tr>
        <tr>
            <td class="footer">
                <p><strong style="color: #1f2937;">{{ config('edutrack.name') }}</strong>, {{ config('edutrack.location') }}</p>
                <p><a href="mailto:{{ config('edutrack.email') }}">{{ config('edutrack.email') }}</a> &middot; {{ config('edutrack.phone') }} &middot; <a href="{{ url('/') }}">{{ preg_replace('#^https?://#', '', url('/')) }}</a></p>
                @yield('footer_extra')
                <p class="made">Website and email by <a href="https://spindlesoftware.com">Spindle Software</a></p>
            </td>
        </tr>
    </table>
</div>
</body>
</html>

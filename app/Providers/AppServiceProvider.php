<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Models\Enrollment::observe(\App\Observers\EnrollmentObserver::class);
        \App\Models\Certificate::observe(\App\Observers\CertificateObserver::class);

        // "Last signed in" on the duplicates page shows which of someone's accounts they really use.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->user instanceof \App\Models\User) {
                $event->user->forceFill(['last_login' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
            }
        });
    }
}

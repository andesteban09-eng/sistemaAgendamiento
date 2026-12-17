<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('api-public', function (Request $request) {
            return Limit::perMinute(60)
                ->by('public-ip:'.$request->ip());
        });

        RateLimiter::for('api-authentication', function (Request $request) {
            $email = $request->input('email');

            $email = is_string($email)
                ? Str::transliterate(Str::lower($email))
                : '';

            return [
                Limit::perMinute(30)
                    ->by('auth-ip:'.$request->ip()),

                Limit::perMinute(5)
                    ->by('auth-email:'.$email.'|'.$request->ip()),
            ];
        });

        RateLimiter::for('api-authenticated', function (Request $request) {
            return Limit::perMinute(60)->by(
                $request->user()
                    ? 'api-user:'.$request->user()->getAuthIdentifier()
                    : 'api-ip:'.$request->ip()
            );
        });

        RateLimiter::for(
            'api-registration',
            function (Request $request) {
                return Limit::perMinute(5)
                    ->by($request->ip());
            }
        );
    }
}

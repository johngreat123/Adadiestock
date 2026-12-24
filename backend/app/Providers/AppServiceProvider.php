<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading, silently discarded attributes and
        // missing attributes during development and tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($proxies = config('shopstock.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', (string) $proxies)));
        }

        // Production is HTTPS only: generated links (photo URLs) use https.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Password::defaults(function () {
            $rule = Password::min(8)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('login', function (Request $request) {
            $raw = trim((string) ($request->input('login') ?? $request->input('email')));
            $who = str_contains($raw, '@') ? mb_strtolower($raw) : (\App\Support\Phone::normalize($raw) ?? $raw);

            return [
                Limit::perMinute(10)->by('login:'.$who.'|'.$request->ip()),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        // Sign-up: a few tries a minute, at most 10 an hour from one address.
        RateLimiter::for('signup', fn (Request $request) => [
            Limit::perMinute(5)->by('signup-m:'.$request->ip()),
            Limit::perHour(10)->by('signup-h:'.$request->ip()),
        ]);

        // Forgot password: few codes per phone and per person.
        RateLimiter::for('forgot', fn (Request $request) => [
            Limit::perMinute(5)->by('forgot-m:'.$request->ip()),
            Limit::perHour(20)->by('forgot-h:'.$request->ip()),
            Limit::perHour(6)->by('forgot-l:'.mb_strtolower(trim((string) $request->input('login')))),
        ]);

        // Typing the code: each code allows 5 tries anyway (PasswordResetController).
        RateLimiter::for('reset', fn (Request $request) => [
            Limit::perMinute(10)->by('reset-m:'.$request->ip()),
            Limit::perHour(40)->by('reset-h:'.$request->ip()),
        ]);

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    }
}

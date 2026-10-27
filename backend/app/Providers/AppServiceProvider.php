<?php

namespace App\Providers;

use App\Http\Middleware\EnsureCandidateSession;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Observers\OrganisationCacheObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Rebuild the cached organisation tree whenever anything it shows
        // changes (see OrganisationCache / OrganisationCacheObserver).
        foreach ([Directorate::class, JobRole::class, Subject::class, Question::class, User::class] as $model) {
            $model::observe(OrganisationCacheObserver::class);
        }

        // Single password policy for every place a password is set (account
        // creation, it-admin reset, user replacing a temporary password):
        // use `Password::defaults()` in validation rules. The breach check
        // sends only the first 5 chars of the password's SHA-1 to the
        // Have I Been Pwned range API (k-anonymity) and lets the password
        // through if the API is unreachable rather than blocking logins.
        Password::defaults(function () {
            $rule = Password::min(10)->letters()->mixedCase()->numbers();

            return config('auth.password_breach_check', true) ? $rule->uncompromised() : $rule;
        });

        // These limiters used to be registered in bootstrap/app.php via
        // `->withRateLimiting(...)`, a method that does not exist on
        // Laravel's ApplicationBuilder - so the application could never
        // boot. Rate limiters are registered from a service provider (the
        // Laravel convention) instead, and the limits come from config()
        // rather than env() so they survive `php artisan config:cache`.
        // Per signed-in user, or per signed-in quiz candidate (a whole exam
        // lab shares one IP), otherwise per IP.
        RateLimiter::for('api', function (Request $request) {
            $candidate = $request->hasSession() ? ($request->session()->get(EnsureCandidateSession::KEY)['invitation'] ?? null) : null;

            // A candidate saves every answer as they click, so twice the usual rate.
            if ($candidate && ! $request->user()) {
                return Limit::perMinute(2 * (int) config('app.api_throttle_per_minute', 60))->by('candidate|' . $candidate);
            }

            return Limit::perMinute((int) config('app.api_throttle_per_minute', 60))
                ->by($request->user()?->id ?: $request->ip());
        });

        // Candidate quiz sign-in: per email, so a lab sharing one IP doesn't
        // block itself, with a high per-IP flood ceiling. Code guessing is
        // also capped by the five-wrong-codes block.
        RateLimiter::for('candidate-sign-in', function (Request $request) {
            return [
                Limit::perMinute(10)->by('email|' . strtolower(trim((string) $request->input('email', '')))),
                Limit::perMinute((int) config('app.two_factor_ip_throttle_per_minute', 300))->by('ip|' . $request->ip()),
            ];
        });

        // Applied to POST /api/v1/login (routes/api.php) so the limit is
        // per email + IP rather than a single global bucket per IP.
        RateLimiter::for('login', function (Request $request) {
            $key = strtolower((string) $request->input('email', '')) . '|' . $request->ip();

            return Limit::perMinute((int) config('app.login_throttle_per_minute', 5))->by($key);
        });

        // Second sign-in step (authenticator code or passkey): counted per
        // sign-in attempt - the challenge token a correct password produced -
        // so people sharing one public IP (an office, the exam hall behind
        // NAT) don't use up each other's tries. A high per-IP ceiling stops a
        // flood of made-up tokens. Code guessing is also capped by the
        // per-account lockout (wrong codes count as failed logins).
        RateLimiter::for('two-factor', function (Request $request) {
            $token = (string) $request->input('challenge_token', '');

            return [
                Limit::perMinute((int) config('app.two_factor_throttle_per_minute', 10))
                    ->by('challenge|' . ($token === '' ? 'none|' . $request->ip() : hash('sha256', $token))),
                Limit::perMinute((int) config('app.two_factor_ip_throttle_per_minute', 300))
                    ->by('ip|' . $request->ip()),
            ];
        });

        // Trusted proxies: only the addresses in TRUSTED_PROXIES are believed
        // for X-Forwarded-*. An empty value means "trust nobody", so a client
        // connecting directly cannot spoof X-Forwarded-For to rotate the IP
        // behind the login throttle or to poison audit-log addresses. This
        // used to default to '*' in bootstrap/app.php, which trusted the
        // calling IP as a proxy and made that spoofing trivial.
        //
        // Configured here (not in bootstrap/app.php) because the middleware
        // callback fires before the config repository is bound, and because
        // reading config() keeps the setting working after config:cache.
        $trustedProxies = config('app.trusted_proxies');

        TrustProxies::at(
            is_string($trustedProxies) && $trustedProxies !== ''
                ? array_map('trim', explode(',', $trustedProxies))
                : [],
        );

        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO,
        );
    }
}

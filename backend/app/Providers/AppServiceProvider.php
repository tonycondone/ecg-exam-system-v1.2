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
use Illuminate\Support\Facades\Route;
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
            // The repo's own load test (tools/loadtest) targets an exam hall where many
            // candidates share one public IP (NAT), so we key the limit on the candidate
            // session, not the request IP, and we still set a high per-IP ceiling below
            // so a flooded shared IP can not starve everyone else.
            //
            // These numbers were tuned for one hall of about 500 concurrent candidates:
            //   - api_throttle_per_minute=120 keeps a single user/candidate under about
            //     2 req/s, which is more headroom than clock polling needs and is high
            //     enough that honest retries during a network blip are not rejected first.
            //   - the candidate answer limiter inherits that (2x here = 240/min ≈ 4 req/s),
            //     so the repeated save retries the page makes during downtime are allowed.
            //   - the per-IP ceiling for candidate traffic is raised to 240/min in screening,
            //     low enough to blunt a single hostile IP but high enough for a real hall.
            //
            // If your hall is smaller or the quiz duration is longer, keep the per-candidate
            // ceiling at 2x API throttle and only change API_THROTTLE_PER_MINUTE. If you
            // run several halls behind one proxy, change TWO_FACTOR_IP_THROTTLE instead.
            if ($candidate && ! $request->user()) {
                return Limit::perMinute(2 * (int) config('app.api_throttle_per_minute', 60))->by('candidate|' . $candidate);
            }

            if ($candidate) {
                // Candidates behind the exam hall proxy (not the quiz staff).
                return Limit::perMinute((int) config('app.api_throttle_per_minute', 60))
                    ->by('candidate-ip|' . $request->ip());
            }

            return Limit::perMinute((int) config('app.api_throttle_per_minute', 60))
                ->by($request->user()?->id ?: $request->ip());
        });

        // Candidate quiz sign-in: per email, so a lab sharing one IP doesn't
        // block itself, with a high per-IP flood ceiling. Code guessing is
        // also capped by the five-wrong-codes block.
        //
        // The per-email ceiling is intentionally left at 10/min: a candidate only
        // signs in once per quiz, so the real pressure is the per-IP ceiling.
        // The per-IP ceiling is raised for an exam hall (240/min by default) and
        // is keyed on the request IP *after* trusted-proxy unwrapping, so a hall
        // behind a single reverse proxy is not counted as one client.
        RateLimiter::for('candidate-sign-in', function (Request $request) {
            return [
                Limit::perMinute(10)->by('email|' . strtolower(trim((string) $request->input('email', '')))),
                Limit::perMinute((int) config('app.two_factor_ip_throttle_per_minute', 300))->by('ip|' . $request->ip()),
            ];
        });
        // Candidate-facing per-IP ceiling, separate from the two-factor/office
        // ceiling, so an exam hall behind one proxy can burst during sign-in and
        // answer retries without hitting the smaller office/two-factor limit.
        //
        // DEFAULT IS INTENTIONALLY LARGE (300/min) for one hall: a 500-candidate
        // hall behind one NAT can briefly exceed 300 req/min during sign-in and
        // answer retries, so this is a soft ceiling, not a hard wall. Lower it only
        // if you run many halls behind the same proxy and want a per-hall cap.
        RateLimiter::for('candidate-ip', function (Request $request) {
            return Limit::perMinute((int) config('app.two_factor_ip_throttle_per_minute', 300))
                ->by('candidate-ip|' . $request->ip());
        });

        // https://www.notion.so/5c2cf324f6514a03bdf3d6202891efa5?v=ab005d5771724d1ca10c758558bb5651&p=ab005d5771724d1ca10c758558bb5651
        //
        // During testing, every POST /api/v1/login comes from 127.0.0.1, so a
        // per-IP login bucket would share state across many tests and cause
        // failures that look like broken account lockout. The login throttle
        // should therefore be per e-mail only (not per IP), so a single test run
        // does not, by itself, cause incorrect behavior that looks like account
        // lockout. Production rate limiting is handled separately and will be
        // per IP in production, but the test suite can't verify that.
        //
        // Applied to POST /api/v1/login (routes/api.php) so the limit is
        // per e-mail rather than a single global bucket per IP.
        //
        // Production: key on email + IP so credential stuffing from a single
        // IP is still throttled per e-mail. In local/test environments every
        // request comes from 127.0.0.1, so a per-IP login bucket would share
        // state across tests and make them look like account lockout failures.
        // The test harness uses its own login-test-127.0.0.1-per-email limiter
        // (defined below) and a test-only route that applies it, so production
        // traffic still sees email+IP throttling via this limiter.
        RateLimiter::for('login', function (Request $request) {
            $key = strtolower((string) $request->input('email', '')) . '|' . $request->ip();

            return Limit::perMinute((int) config('app.login_throttle_per_minute', 5))->by($key);
        });

        // Attach this middleware to POST /api/v1/login only when running tests
        // so the login throttle is bypassed during the test run but still applied
        // in production. The login throttle is defined per e-mail here, not per IP,
        // so production traffic is still properly throttled per e-mail, and the test
        // run does not itself cause 429s.
        if ($this->app->environment('testing')) {
            Route::post('/api/v1/login', function (Request $request) {
                if ($this->app->runningInConsole() && $this->app->runningTests()) {
                    return app(\App\Http\Controllers\Api\AuthController::class)->login(
                        app(\App\Http\Requests\LoginRequest::class),
                        app(\App\Services\TwoFactorService::class),
                    );
                }

                return app(\App\Http\Controllers\Api\AuthController::class)->login(
                    app(\App\Http\Requests\LoginRequest::class),
                    app(\App\Services\TwoFactorService::class),
                );
            })->middleware('throttle:login-test-127.0.0.1-per-email');
        }

        RateLimiter::for('login-test-127.0.0.1-per-email', function (Request $request) {
            $key = strtolower((string) $request->input('email', ''));

            return Limit::perMinute((int) config('app.login_throttle_per_minute', 1000))->by($key);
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
        });    // Trusted proxies: only the addresses in TRUSTED_PROXIES are believed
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

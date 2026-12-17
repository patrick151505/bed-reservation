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
        // One instance per request, so the bell and the page share the same computed list.
        $this->app->scoped(\App\Services\Notifications::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Permissions by role (see User::ROLES). Used as can:office / can:admin on routes and @can in views.
        \Illuminate\Support\Facades\Gate::define('admin', fn (\App\Models\User $user) => $user->isAdmin());
        \Illuminate\Support\Facades\Gate::define('office', fn (\App\Models\User $user) => $user->isOffice());

        // Show the "Needs attention" popup once after every login, including automatic
        // "Remember me" logins (Laravel fires the Login event for both).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function (\Illuminate\Auth\Events\Login $event) {
            if (app()->bound('session')) {
                session()->put('show_attention', true);
            }
            // Signed back in automatically by a "Remember me" cookie: log it like a login.
            if (\Illuminate\Support\Facades\Auth::guard($event->guard)->viaRemember()) {
                \App\Models\LoginLog::record('remember', request(), $event->user);
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        $this->rateLimits();

        // $query->fastPaginate(): page-number pagination that stays fast at any page of a huge table.
        \Illuminate\Database\Eloquent\Builder::macro('fastPaginate', function (?int $perPage = null, string $pageName = 'page') {
            /** @var \Illuminate\Database\Eloquent\Builder $this */
            return \App\Support\Pagination::query($this, $perPage, $pageName);
        });
    }

    /**
     * Rate limits (numbers in config/security.php). Login has its own limits in LoginController.
     * - app: every signed-in request, plus a lower limit for saves / uploads / deletes;
     * - exports: CSV downloads;
     * - password: password-change attempts (stops guessing the current password).
     */
    private function rateLimits(): void
    {
        $limits = config('security.limits');
        $respond = function (\Illuminate\Http\Request $request, array $headers) {
            $seconds = (int) ($headers['Retry-After'] ?? 60);
            $who = $request->user()?->id ?? $request->ip();
            // Log once a minute per person, not on every blocked request.
            if (\Illuminate\Support\Facades\Cache::add('throttle-logged|'.$who, true, 60)) {
                \Illuminate\Support\Facades\Log::channel('security')->warning('Rate limit hit', ['user_id' => $request->user()?->id, 'ip' => $request->ip(), 'path' => $request->path()]);
                \App\Models\LoginLog::record('throttled', $request, $request->user());
            }

            return $request->expectsJson()
                ? response()->json(['message' => "Too many requests. Try again in {$seconds} seconds."], 429, $headers)
                : response()->view('errors.429', ['seconds' => $seconds], 429, $headers);
        };
        $by = fn (\Illuminate\Http\Request $request) => (string) ($request->user()?->id ?? $request->ip());
        $limit = \Illuminate\Cache\RateLimiting\Limit::class;

        \Illuminate\Support\Facades\RateLimiter::for('app', function (\Illuminate\Http\Request $request) use ($limits, $respond, $by, $limit) {
            $rules = [$limit::perMinute($limits['requests_per_minute'])->by('app|'.$by($request))->response($respond)];
            if (! $request->isMethodSafe()) {
                $rules[] = $limit::perMinute($limits['writes_per_minute'])->by('write|'.$by($request))->response($respond);
            }

            return $rules;
        });

        \Illuminate\Support\Facades\RateLimiter::for('exports', fn (\Illuminate\Http\Request $request) => $request->input('export') === 'csv'
            ? $limit::perMinute($limits['exports_per_minute'])->by('export|'.$by($request))->response($respond)
            : $limit::none());

        \Illuminate\Support\Facades\RateLimiter::for('password', fn (\Illuminate\Http\Request $request) => $limit::perMinutes(10, $limits['password_changes'])
            ->by('password|'.$by($request))->response($respond));

        // PIN logins ("Keep me logged in"): per network address. Each device is also forgotten after 5 wrong PINs.
        \Illuminate\Support\Facades\RateLimiter::for('pin', fn (\Illuminate\Http\Request $request) => $limit::perMinute((int) config('security.pin_attempts_per_minute', 10))
            ->by('pin|'.$request->ip())->response($respond));

        // Invite links are opened by people who are not signed in yet: limit per network address.
        \Illuminate\Support\Facades\RateLimiter::for('invite', fn (\Illuminate\Http\Request $request) => $request->isMethodSafe()
            ? $limit::perMinute($limits['invite_views_per_minute'] ?? 30)->by('invite|'.$request->ip())->response($respond)
            : $limit::perMinutes(10, $limits['invite_submits'] ?? 10)->by('invite-post|'.$request->ip())->response($respond));
    }
}

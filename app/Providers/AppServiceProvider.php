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
        // Show the "Needs attention" popup once after every login, including automatic
        // "Remember me" logins (Laravel fires the Login event for both).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function () {
            if (app()->bound('session')) {
                session()->put('show_attention', true);
            }
        });

        // $query->fastPaginate(): page-number pagination that stays fast at any page of a huge table.
        \Illuminate\Database\Eloquent\Builder::macro('fastPaginate', function (?int $perPage = null, string $pageName = 'page') {
            /** @var \Illuminate\Database\Eloquent\Builder $this */
            return \App\Support\Pagination::query($this, $perPage, $pageName);
        });
    }
}

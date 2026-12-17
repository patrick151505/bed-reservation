@props(['title' => 'Dashboard', 'breadcrumb' => null])

@php
    // Sidebar menu. 'route' => null means the module is not built yet; 'children' makes a submenu.
    $menu = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard'],
        ['label' => 'Bookings', 'icon' => 'document', 'children' => [
            ['label' => 'Quotations', 'route' => 'quotations.index'],
            ['label' => 'Availability', 'route' => 'availability.index'],
            ['label' => 'Bed Locations', 'route' => 'locations.index'],
        ]],
        ['label' => 'Inventory', 'icon' => 'bed', 'can' => 'office', 'children' => [
            ['label' => 'Products', 'route' => 'products.index'],
            ['label' => 'Warehouses', 'route' => 'warehouses.index'],
        ]],
        ['label' => 'Clients', 'icon' => 'building', 'can' => 'office', 'children' => [
            ['label' => 'All Clients', 'route' => 'clients.index'],
            ['label' => 'Balances & Payments', 'route' => 'payments.index'],
        ]],
        ['label' => 'Pricing', 'icon' => 'tag', 'can' => 'office', 'children' => [
            ['label' => 'Pricing Tiers', 'route' => 'pricing-tiers.index'],
            ['label' => 'Add-ons & Fees', 'route' => 'addons.index'],
        ]],
        ['label' => 'Reports', 'icon' => 'chart', 'can' => 'office', 'children' => [
            ['label' => 'Overview', 'route' => 'reports.index', 'match' => 'reports.index'],
            ['label' => 'Sales', 'route' => 'reports.sales', 'match' => 'reports.sales'],
            ['label' => 'Collections', 'route' => 'reports.collections', 'match' => 'reports.collections'],
            ['label' => 'Receivables Aging', 'route' => 'reports.aging', 'match' => 'reports.aging'],
            ['label' => 'Bed Utilization', 'route' => 'reports.utilization', 'match' => 'reports.utilization'],
            ['label' => 'Client Summary', 'route' => 'reports.clients', 'match' => 'reports.clients'],
        ]],
        ['label' => 'System', 'icon' => 'cog', 'children' => [
            ['label' => 'Settings', 'route' => 'settings.edit', 'can' => 'admin'],
            ['label' => 'Notifications', 'route' => 'notifications.index'],
            ['label' => "What's New", 'route' => 'changelog', 'match' => 'changelog', 'new_badge' => true],
            ['label' => 'Users', 'route' => 'users.index', 'can' => 'admin'],
            ['label' => 'Login Logs', 'route' => 'login-logs.index', 'match' => 'login-logs.*', 'can' => 'admin'],
            ['label' => 'Backups', 'route' => 'backups.index', 'match' => 'backups.*', 'can' => 'admin'],
        ]],
    ];
    // A link is active for its whole module (quotations.* …), or only its own route when it sets 'match'.
    // Hide what this user's role can't open ('can' => 'office' / 'admin').
    $allowed = fn (array $item) => ! isset($item['can']) || auth()->user()?->can($item['can']);
    $menu = collect($menu)->filter($allowed)
        ->map(fn ($item) => isset($item['children']) ? ['children' => array_values(array_filter($item['children'], $allowed))] + $item : $item)
        ->all();
    $isActive = fn (?string $route, ?string $match = null) => $route && request()->routeIs($match ?? \Illuminate\Support\Str::before($route, '.').'*');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="robots" content="noindex, nofollow, noarchive">
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700" rel="stylesheet" />

    {{-- Apply the saved layout before the page paints (default: boxed) --}}
    <script>
        if (localStorage.getItem('layout') === 'full') document.documentElement.classList.add('layout-full');
        if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased" data-app-version="{{ \App\Http\Controllers\ChangelogController::version() }}">
<div data-shell class="mx-auto flex min-h-screen max-w-[1600px] gap-0 p-0 transition-[padding,max-width] lg:items-start lg:gap-6 lg:p-6">
    {{-- Mobile backdrop --}}
    <div data-sidebar-backdrop class="fixed inset-0 z-30 hidden bg-ink/30 lg:hidden"></div>

    {{-- Sidebar --}}
    <aside data-sidebar
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-surface px-5 py-7 transition-transform
                  lg:static lg:h-auto lg:min-h-[calc(100vh-3rem)] lg:translate-x-0 lg:self-start lg:rounded-3xl lg:shadow-[var(--shadow-soft)]">
        <x-logo class="h-9 self-start px-2" />

        <nav class="mt-10 flex-1 space-y-1.5 overflow-y-auto">
            @foreach ($menu as $item)
                @if (isset($item['children']))
                    @php $groupActive = collect($item['children'])->contains(fn ($child) => $isActive($child['route'], $child['match'] ?? null)); @endphp
                    <details class="group/nav" data-keep-open @if ($groupActive) open @endif>
                        <summary @class(['nav-link cursor-pointer list-none [&::-webkit-details-marker]:hidden', 'font-medium text-ink' => $groupActive])>
                            <x-icon :name="$item['icon']" />
                            <span class="flex-1">{{ $item['label'] }}</span>
                            <svg class="size-4 transition-transform group-open/nav:rotate-90" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                        </summary>
                        <div class="relative ml-7 mt-1 space-y-1 border-l border-line pl-3">
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['route'] ? route($child['route']) : '#' }}"
                                   @class(['nav-sublink', 'nav-sublink-active' => $isActive($child['route'], $child['match'] ?? null), 'opacity-60' => ! $child['route']])
                                   @if (! $child['route']) title="Coming soon" @endif>
                                    {{ $child['label'] }}
                                    @if ($child['new_badge'] ?? false)
                                        <span data-new-version-dot class="ml-1.5 hidden rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-semibold uppercase leading-none text-white">New</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </details>
                @else
                    <a href="{{ $item['route'] ? route($item['route']) : '#' }}"
                       @class(['nav-link', 'nav-link-active' => $isActive($item['route']), 'opacity-60' => ! $item['route']])
                       @if (! $item['route']) title="Coming soon" @endif>
                        <x-icon :name="$item['icon']" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </nav>

        {{-- Illustration card like the reference design --}}
        <div class="mt-6 rounded-2xl bg-panel p-4 text-center">
            <div class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-peach/25 text-peach">
                <x-icon name="bed" class="size-8" />
            </div>
            <p class="text-xs text-muted">Check bed availability for any date</p>
            <a href="{{ route('availability.index') }}" class="btn-primary mt-3 w-full py-2.5">Check Availability</a>
        </div>
    </aside>

    {{-- Main panel --}}
    <main data-main class="flex min-w-0 flex-1 flex-col bg-panel px-4 py-5 sm:px-8 sm:py-6 lg:min-h-[calc(100vh-3rem)] lg:rounded-3xl lg:shadow-[var(--shadow-soft)]">
        {{-- Top bar --}}
        <header class="mb-5 flex items-center justify-between gap-3 sm:mb-7 sm:gap-4">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" data-sidebar-toggle class="shrink-0 rounded-xl bg-surface p-2.5 text-ink shadow-sm lg:hidden" aria-label="Open menu">
                    <x-icon name="menu" />
                </button>
                <p class="min-w-0 truncate text-sm text-muted">
                    <span class="uppercase tracking-wide {{ $breadcrumb ? 'hidden sm:inline' : '' }}">Dashboard</span>
                    @if ($breadcrumb)
                        <span class="mx-1 hidden sm:inline">/</span><span class="font-medium text-ink">{{ $breadcrumb }}</span>
                    @endif
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-1 sm:gap-3">
                @can('office')
                <a href="{{ route('quotations.create') }}" class="hidden h-9 items-center gap-2 rounded-xl bg-surface px-4 text-xs font-medium leading-none text-ink shadow-sm transition hover:text-brand-dark sm:inline-flex">
                    New Quotation <x-icon name="arrow-right" class="size-4" />
                </a>
                @endcan

                <button type="button" data-theme-toggle class="grid size-9 place-items-center text-muted transition hover:text-ink"
                        title="Toggle dark mode" aria-label="Toggle dark mode">
                    <x-icon name="moon" class="size-6 dark:hidden" />
                    <x-icon name="sun" class="hidden size-6 dark:block" />
                </button>

                <button type="button" data-layout-toggle class="hidden size-9 place-items-center text-muted transition hover:text-ink lg:grid"
                        title="Toggle fullscreen layout" aria-label="Toggle fullscreen layout">
                    <x-icon name="expand" class="size-6 [.layout-full_&]:hidden" />
                    <x-icon name="collapse" class="hidden size-6 [.layout-full_&]:block" />
                </button>

                @include('notifications._bell')

                {{-- User menu --}}
                <details class="relative">
                    <summary class="flex h-9 cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden">
                        <x-avatar :user="auth()->user()" />
                    </summary>
                    <div class="absolute right-0 z-20 mt-3 w-56 max-w-[calc(100vw-2rem)] rounded-2xl bg-surface p-2 shadow-[var(--shadow-soft)]">
                        <div class="border-b border-line px-3 py-2">
                            <p class="truncate text-sm font-medium">{{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-muted">{{ auth()->user()->email }}</p>
                            <x-badge :color="auth()->user()->roleColor()" class="mt-1.5">{{ auth()->user()->roleLabel() }}</x-badge>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-sm transition hover:bg-panel">
                            <x-icon name="users" class="size-4" /> My Profile
                        </a>
                        @can('admin')
                            <a href="{{ route('users.index') }}" class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm transition hover:bg-panel">
                                <x-icon name="lock" class="size-4" /> Manage Users
                            </a>
                        @endcan
                                                <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="mt-1 flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm text-coral transition hover:bg-coral/10">
                                <x-icon name="logout" class="size-4" /> Log out
                            </button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <x-flash />

        {{ $slot }}

        {{-- Footer: client brand + developer credit --}}
        <footer class="mt-auto pt-10">
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-5 text-xs text-muted">
            <p>&copy; {{ date('Y') }} IKF &middot; Bed Reservation System &middot;
                <a href="{{ route('changelog') }}" class="font-medium hover:text-ink" title="What's new">Version {{ \App\Http\Controllers\ChangelogController::version() }}</a>
                <span data-new-version-dot class="ml-1 hidden rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-semibold uppercase leading-none text-white">New</span>
            </p>
            <p>Developed by <a href="http://codeworkssolution.com/" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-dark hover:underline dark:text-brand">CodeWorks Solution</a></p>
            </div>
        </footer>
    </main>
</div>

@if (session()->pull('show_attention'))
    @include('notifications._login-popup')
@endif
@auth
    @php($lockMinutes = \App\Http\Controllers\Auth\LockController::minutes())
    @if ($lockMinutes > 0)
        {{-- Auto-lock: shown over the page after the idle minutes (Settings). The page underneath is kept. --}}
        <div data-auto-lock data-minutes="{{ $lockMinutes }}" data-lock-url="{{ route('lock.lock') }}"
             data-activity-url="{{ route('lock.activity') }}" data-login-url="{{ route('login') }}"
             class="fixed inset-0 z-[100] hidden items-center justify-center bg-[#f8ecec]/80 p-4 backdrop-blur-2xl" role="dialog" aria-modal="true" aria-label="Screen locked">
            <div class="w-full max-w-[420px] rounded-[28px] border border-white/70 bg-[#fffbfa] px-5 py-8 shadow-[0_20px_50px_-20px_rgba(170,40,45,0.3)] sm:px-10">
                @include('auth._lock-form', ['user' => auth()->user(), 'usesPin' => (bool) \App\Http\Controllers\Auth\LockController::device(request()), 'minutes' => $lockMinutes])
            </div>
        </div>
    @endif
@endauth
</body>
</html>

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
        ['label' => 'Inventory', 'icon' => 'bed', 'children' => [
            ['label' => 'Products', 'route' => 'products.index'],
            ['label' => 'Warehouses', 'route' => 'warehouses.index'],
        ]],
        ['label' => 'Clients', 'icon' => 'building', 'children' => [
            ['label' => 'All Clients', 'route' => 'clients.index'],
            ['label' => 'Balances & Payments', 'route' => 'payments.index'],
        ]],
        ['label' => 'Pricing', 'icon' => 'tag', 'children' => [
            ['label' => 'Pricing Tiers', 'route' => 'pricing-tiers.index'],
            ['label' => 'Add-ons & Fees', 'route' => 'addons.index'],
        ]],
        ['label' => 'Reports', 'icon' => 'chart', 'route' => null],
        ['label' => 'System', 'icon' => 'cog', 'children' => [
            ['label' => 'Settings', 'route' => 'settings.edit'],
            ['label' => 'Notifications', 'route' => 'notifications.index'],
            ['label' => 'Users', 'route' => null],
        ]],
    ];
    $isActive = fn (?string $route) => $route && request()->routeIs(\Illuminate\Support\Str::before($route, '.').'*');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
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
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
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
                    @php $groupActive = collect($item['children'])->contains(fn ($child) => $isActive($child['route'])); @endphp
                    <details class="group/nav" data-keep-open @if ($groupActive) open @endif>
                        <summary @class(['nav-link cursor-pointer list-none [&::-webkit-details-marker]:hidden', 'font-medium text-ink' => $groupActive])>
                            <x-icon :name="$item['icon']" />
                            <span class="flex-1">{{ $item['label'] }}</span>
                            <svg class="size-4 transition-transform group-open/nav:rotate-90" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                        </summary>
                        <div class="relative ml-7 mt-1 space-y-1 border-l border-line pl-3">
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['route'] ? route($child['route']) : '#' }}"
                                   @class(['nav-sublink', 'nav-sublink-active' => $isActive($child['route']), 'opacity-60' => ! $child['route']])
                                   @if (! $child['route']) title="Coming soon" @endif>
                                    {{ $child['label'] }}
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
    <main data-main class="flex min-w-0 flex-1 flex-col bg-panel px-5 py-6 sm:px-8 lg:min-h-[calc(100vh-3rem)] lg:rounded-3xl lg:shadow-[var(--shadow-soft)]">
        {{-- Top bar --}}
        <header class="mb-7 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <button type="button" data-sidebar-toggle class="rounded-xl bg-surface p-2 text-ink shadow-sm lg:hidden">
                    <x-icon name="menu" />
                </button>
                <p class="text-sm text-muted">
                    <span class="uppercase tracking-wide">Dashboard</span>
                    @if ($breadcrumb)
                        <span class="mx-1">/</span><span class="font-medium text-ink">{{ $breadcrumb }}</span>
                    @endif
                </p>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                <a href="{{ route('quotations.create') }}" class="hidden items-center gap-2 rounded-xl bg-surface px-4 py-2 text-xs font-medium text-ink shadow-sm transition hover:text-brand-dark sm:inline-flex">
                    New Quotation <x-icon name="arrow-right" class="size-4" />
                </a>

                <button type="button" data-theme-toggle class="text-muted transition hover:text-ink"
                        title="Toggle dark mode" aria-label="Toggle dark mode">
                    <x-icon name="moon" class="size-6 dark:hidden" />
                    <x-icon name="sun" class="hidden size-6 dark:block" />
                </button>

                <button type="button" data-layout-toggle class="hidden text-muted transition hover:text-ink lg:block"
                        title="Toggle fullscreen layout" aria-label="Toggle fullscreen layout">
                    <x-icon name="expand" class="size-6 [.layout-full_&]:hidden" />
                    <x-icon name="collapse" class="hidden size-6 [.layout-full_&]:block" />
                </button>

                @include('notifications._bell')

                {{-- User menu --}}
                <details class="relative">
                    <summary class="flex cursor-pointer list-none items-center gap-2">
                        <x-avatar :user="auth()->user()" />
                    </summary>
                    <div class="absolute right-0 z-20 mt-3 w-56 rounded-2xl bg-surface p-2 shadow-[var(--shadow-soft)]">
                        <div class="border-b border-line px-3 py-2">
                            <p class="truncate text-sm font-medium">{{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-muted">{{ auth()->user()->email }}</p>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-sm transition hover:bg-panel">
                            <x-icon name="users" class="size-4" /> My Profile
                        </a>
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
    </main>
</div>

@if (session()->pull('show_attention'))
    @include('notifications._login-popup')
@endif
</body>
</html>

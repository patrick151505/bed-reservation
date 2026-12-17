{{-- Login-style page: welcome panel on the left, floating card on the right (login, PIN). --}}
@props(['title' => 'Log in'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="robots" content="noindex, nofollow, noarchive">
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Log in' }} · {{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f8ecec] font-sans text-[#34292b] antialiased">
<div class="flex min-h-screen items-center justify-center p-4 sm:p-8">
    <div class="relative grid w-full max-w-[1120px] overflow-hidden rounded-[32px] bg-gradient-to-br from-[#fbf3ef] to-[#f5e8e2]
                shadow-[0_30px_80px_-30px_rgba(170,40,45,0.28)] lg:min-h-[680px] lg:grid-cols-[1.15fr_1fr]">

        {{-- Left: welcome + illustration --}}
        <div class="relative hidden flex-col lg:flex">
            <div class="px-12 pt-10">
                <x-logo class="h-10 self-start" />

                <h1 class="mt-14 flex items-center gap-3 text-[40px] font-semibold leading-tight tracking-tight text-[#3b2a2c]">
                    Welcome back!
                    <svg class="size-8 text-[#f7c948]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2c.6 4.8 2.7 7.2 8 8-5.3.8-7.4 3.2-8 8-.6-4.8-2.7-7.2-8-8 5.3-.8 7.4-3.2 8-8z"/>
                    </svg>
                </h1>
                <p class="mt-3 max-w-xs text-[17px] leading-relaxed text-[#6b5a5c]">
                    Log in to manage beds, reservations and quotations.
                </p>
            </div>

            <div class="mt-auto">
                @if (file_exists(public_path('images/login-illustration.png')))
                    <img src="{{ asset('images/login-illustration.png') }}" alt="" class="w-full">
                @else
                    <x-login-illustration class="w-full" />
                @endif
            </div>
        </div>

        {{-- Right: floating form card --}}
        <div class="flex items-center p-4 sm:p-8 lg:py-10 lg:pl-0 lg:pr-10">
            <div class="w-full rounded-[28px] border border-white/70 bg-[#fffbfa] px-7 py-10 shadow-[0_20px_50px_-20px_rgba(170,40,45,0.2)] sm:px-11">
                <x-logo class="mx-auto mb-8 h-9 lg:hidden" />

                {{ $slot }}

                <p class="mt-8 text-center text-xs text-[#a8999b]">
                    Admin access only &middot; &copy; {{ date('Y') }} IKF
                    <span class="mt-1 block">Developed by <a href="http://codeworkssolution.com/" target="_blank" rel="noopener noreferrer" class="font-medium text-[#b81d22] hover:underline">CodeWorks Solution</a></span>
                </p>
            </div>
        </div>
    </div>
</div>
</body>
</html>

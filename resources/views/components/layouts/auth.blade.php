{{-- Login-style page: one centred card (login, PIN, set PIN, screen locked). --}}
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
<main class="flex min-h-screen flex-col items-center justify-center px-4 py-8 sm:py-12">
    <div class="w-full max-w-[420px] rounded-[28px] border border-white/70 bg-[#fffbfa] px-5 py-8
                shadow-[0_20px_50px_-20px_rgba(170,40,45,0.25)] sm:px-10 sm:py-10">
        <x-logo class="mx-auto mb-7 h-9" />

        {{ $slot }}
    </div>

    <p class="mt-6 text-center text-xs text-[#a8999b]">
        Admin access only &middot; &copy; {{ date('Y') }} IKF
        <span class="mt-1 block">Developed by <a href="http://codeworkssolution.com/" target="_blank" rel="noopener noreferrer" class="font-medium text-[#b81d22] hover:underline">CodeWorks Solution</a></span>
    </p>
</main>
</body>
</html>

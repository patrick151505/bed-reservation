<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in · {{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#efe8f7] font-sans text-[#3d3553] antialiased">
<div class="flex min-h-screen items-center justify-center p-4 sm:p-8">
    <div class="relative grid w-full max-w-[1120px] overflow-hidden rounded-[32px] bg-gradient-to-br from-[#fbf3ef] to-[#f5e8e2]
                shadow-[0_30px_80px_-30px_rgba(110,80,170,0.35)] lg:min-h-[680px] lg:grid-cols-[1.15fr_1fr]">

        {{-- Left: welcome + illustration --}}
        <div class="relative hidden flex-col lg:flex">
            <div class="px-12 pt-10">
                <x-logo class="h-10 self-start" />

                <h1 class="mt-14 flex items-center gap-3 text-[40px] font-semibold leading-tight tracking-tight text-[#463c66]">
                    Welcome back!
                    <svg class="size-8 text-[#f7c948]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2c.6 4.8 2.7 7.2 8 8-5.3.8-7.4 3.2-8 8-.6-4.8-2.7-7.2-8-8 5.3-.8 7.4-3.2 8-8z"/>
                    </svg>
                </h1>
                <p class="mt-3 max-w-xs text-[17px] leading-relaxed text-[#5d5572]">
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
            <div class="w-full rounded-[28px] border border-white/70 bg-[#fffbfa] px-7 py-10 shadow-[0_20px_50px_-20px_rgba(110,80,170,0.25)] sm:px-11">
                <x-logo class="mx-auto mb-8 h-9 lg:hidden" />

                <div class="text-center">
                    <h2 class="text-[28px] font-semibold tracking-tight text-[#3d3553]">Log in to your account</h2>
                    <p class="mt-2 text-sm text-[#6d6583]">We're happy to see you again!</p>
                </div>

                @if ($errors->any())
                    <div class="mt-6 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-sm text-[#c2485a]">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="mb-2 block text-sm font-medium">Email address</label>
                        <div class="flex items-center gap-3 rounded-2xl border border-[#e7dfee] bg-white px-2.5 py-2 transition
                                    focus-within:border-[#c9b6f2] focus-within:ring-4 focus-within:ring-[#e9e0fb]">
                            <span class="grid size-9 place-items-center rounded-xl bg-[#efe8fb] text-[#9b7fe0]">
                                <x-icon name="mail" class="size-5" />
                            </span>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                                   autocomplete="username" placeholder="Enter your email"
                                   class="w-full bg-transparent py-1.5 text-sm outline-none placeholder:text-[#9d96ae]">
                        </div>
                    </div>

                    <div>
                        <label for="password" class="mb-2 block text-sm font-medium">Password</label>
                        <div class="flex items-center gap-3 rounded-2xl border border-[#e7dfee] bg-white px-2.5 py-2 transition
                                    focus-within:border-[#c9b6f2] focus-within:ring-4 focus-within:ring-[#e9e0fb]">
                            <span class="grid size-9 place-items-center rounded-xl bg-[#efe8fb] text-[#9b7fe0]">
                                <x-icon name="lock" class="size-5" />
                            </span>
                            <input id="password" name="password" type="password" required autocomplete="current-password"
                                   placeholder="Enter your password"
                                   class="w-full bg-transparent py-1.5 text-sm outline-none placeholder:text-[#9d96ae]">
                            <button type="button" data-toggle-password="password" aria-label="Show password"
                                    class="mr-1 text-[#9d96ae] transition hover:text-[#6d6583]">
                                <x-icon name="eye" class="size-5" />
                            </button>
                        </div>
                    </div>

                    <label class="flex w-fit cursor-pointer items-center gap-2 text-sm text-[#6d6583]">
                        <input type="checkbox" name="remember" class="size-4 accent-[#9b7fe0]">
                        Keep me logged in
                    </label>

                    <button type="submit"
                            class="w-full rounded-2xl bg-gradient-to-b from-[#a98fe6] to-[#9277dc] px-4 py-3.5 text-[15px] font-medium text-white
                                   shadow-[0_10px_24px_-10px_rgba(146,119,220,0.8)] transition hover:brightness-105
                                   focus:outline-none focus:ring-4 focus:ring-[#e1d6fa]">
                        Log in
                    </button>
                </form>

                <p class="mt-8 text-center text-xs text-[#9d96ae]">
                    Admin access only &middot; &copy; {{ date('Y') }} CodeWorks Solution
                </p>
            </div>
        </div>
    </div>
</div>
</body>
</html>

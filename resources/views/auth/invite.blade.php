{{-- The page behind an invite link. $invite is null when the link is unknown, used or expired. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invite ? 'Create your account' : 'Invite link not valid' }} · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f8ecec] font-sans text-[#34292b] antialiased">
<div class="flex min-h-screen items-center justify-center p-4 sm:p-8">
    <div class="w-full max-w-md rounded-[28px] border border-white/70 bg-[#fffbfa] px-6 py-9 shadow-[0_20px_50px_-20px_rgba(170,40,45,0.2)] sm:px-10">
        <x-logo class="mx-auto mb-7 h-9" />

        @if (! $invite)
            <div class="text-center">
                <h1 class="text-2xl font-semibold tracking-tight">This invite link doesn't work</h1>
                <p class="mt-3 text-sm leading-relaxed text-[#7a6a6c]">
                    It may have expired, been used already, or been replaced by a newer link.
                    Ask your admin to send you a new invite link.
                </p>
                <a href="{{ route('login') }}" class="mt-7 inline-block text-sm font-medium text-[#b81d22] hover:underline">Already have an account? Log in</a>
            </div>
        @elseif (auth()->check())
            <div class="text-center">
                <h1 class="text-2xl font-semibold tracking-tight">You're signed in</h1>
                <p class="mt-3 text-sm leading-relaxed text-[#7a6a6c]">
                    You're logged in as <b>{{ auth()->user()->name }}</b>. This invite is for <b>{{ $invite->email }}</b>.
                    To use it, log out first, or send the link to the person it's for.
                </p>
                <div class="mt-7 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('dashboard') }}" class="rounded-2xl border border-[#f0dfdf] bg-white px-5 py-3 text-sm font-medium">Back to dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-2xl bg-[#e3262b] px-5 py-3 text-sm font-medium text-white">Log out</button>
                    </form>
                </div>
            </div>
        @else
            <div class="text-center">
                <h1 class="text-2xl font-semibold tracking-tight">Create your account</h1>
                <p class="mt-2 text-sm text-[#7a6a6c]">
                    You're invited as <b class="text-[#34292b]">{{ $invite->roleLabel() }}</b>. Set a password to finish.
                </p>
            </div>

            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-sm text-[#c2485a]">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('invite.store', $token) }}" class="mt-7 space-y-4">
                @csrf
                <div>
                    <label class="mb-1.5 block text-sm font-medium">Email (you'll log in with this)</label>
                    <p class="rounded-2xl border border-[#f0dfdf] bg-[#fbf3f1] px-4 py-3 text-sm [overflow-wrap:anywhere]">{{ $invite->email }}</p>
                </div>
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium">Your full name</label>
                    <input id="name" name="name" value="{{ old('name', $invite->name) }}" required maxlength="255" autocomplete="name"
                           class="w-full rounded-2xl border border-[#f0dfdf] bg-white px-4 py-3 text-sm outline-none focus:border-[#f2a6a8] focus:ring-4 focus:ring-[#fde3e3]">
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-sm font-medium">Password</label>
                    <div class="flex items-center rounded-2xl border border-[#f0dfdf] bg-white pr-3 focus-within:border-[#f2a6a8] focus-within:ring-4 focus-within:ring-[#fde3e3]">
                        <input id="password" name="password" type="password" required autocomplete="new-password"
                               class="w-full rounded-2xl bg-transparent px-4 py-3 text-sm outline-none">
                        <button type="button" data-toggle-password="password" aria-label="Show password" class="text-[#a8999b] hover:text-[#7a6a6c]">
                            <x-icon name="eye" class="size-5" />
                        </button>
                    </div>
                    <p class="mt-1.5 text-xs text-[#a8999b]">At least 8 characters, with letters and numbers.</p>
                </div>
                <div>
                    <label for="password_confirmation" class="mb-1.5 block text-sm font-medium">Repeat password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                           class="w-full rounded-2xl border border-[#f0dfdf] bg-white px-4 py-3 text-sm outline-none focus:border-[#f2a6a8] focus:ring-4 focus:ring-[#fde3e3]">
                </div>
                <button type="submit"
                        class="w-full rounded-2xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3.5 text-[15px] font-medium text-white
                               shadow-[0_10px_24px_-10px_rgba(212,35,42,0.55)] transition hover:brightness-105 focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]">
                    Create account
                </button>
                <p class="text-center text-xs text-[#a8999b]">This link works once and expires {{ $invite->expires_at->format('M j, Y') }}.</p>
            </form>
        @endif

        <p class="mt-8 text-center text-xs text-[#a8999b]">
            &copy; {{ date('Y') }} IKF
            <span class="mt-1 block">Developed by <a href="http://codeworkssolution.com/" target="_blank" rel="noopener noreferrer" class="font-medium text-[#b81d22] hover:underline">CodeWorks Solution</a></span>
        </p>
    </div>
</div>
</body>
</html>

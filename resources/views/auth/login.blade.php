@php
    $input = 'w-full rounded-xl border border-[#f0dfdf] bg-white px-4 py-3 text-sm outline-none transition placeholder:text-[#a8999b]
              focus:border-[#f2a6a8] focus:ring-4 focus:ring-[#fde3e3]';
    $button = 'w-full rounded-xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3 text-[15px] font-medium text-white
               shadow-[0_10px_24px_-12px_rgba(212,35,42,0.6)] transition hover:brightness-105 focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]';
    $firstName = $device ? (\Illuminate\Support\Str::before($device->user->name, ' ') ?: $device->user->name) : null;
@endphp

<x-layouts.auth :title="$device ? 'Enter PIN' : 'Log in'">
    @if ($device)
        {{-- Remembered device: only the 6-digit PIN is needed. --}}
        <div class="text-center">
            <x-avatar :user="$device->user" size="size-14 text-base" class="mx-auto mb-3" />
            <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Welcome back, {{ $firstName }}!</h1>
            <p class="mt-1.5 text-sm text-[#7a6a6c]">Enter your 6-digit PIN to log in.</p>
        </div>

        @if ($errors->any())
            <p class="mt-5 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-center text-sm text-[#c2485a]">{{ $errors->first() }}</p>
        @endif

        <form method="POST" action="{{ route('pin.unlock') }}" class="mt-6 space-y-5">
            @csrf
            <x-pin-input autofocus autosubmit />
            <button type="submit" class="{{ $button }}">Log in</button>
        </form>

        <div class="mt-5 space-y-2 text-center text-sm">
            <a href="{{ route('login', ['password' => 1]) }}" class="block font-medium text-[#b81d22] hover:underline">Use password instead</a>
            <form method="POST" action="{{ route('pin.forget') }}">
                @csrf
                <button type="submit" class="text-[#7a6a6c] hover:text-[#b81d22] hover:underline">Not {{ $firstName }}? Forget this device</button>
            </form>
        </div>
    @else
        <div class="text-center">
            <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Log in to your account</h1>
            <p class="mt-1.5 text-sm text-[#7a6a6c]">Welcome back! Please enter your details.</p>
        </div>

        @if ($errors->any())
            <p class="mt-5 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-sm text-[#c2485a]">{{ $errors->first() }}</p>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       autocomplete="username" placeholder="you@example.com" class="{{ $input }}">
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium">Password</label>
                <div class="relative">
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           placeholder="Enter your password" class="{{ $input }} pr-11">
                    <button type="button" data-toggle-password="password" aria-label="Show password"
                            class="absolute inset-y-0 right-0 grid w-11 place-items-center text-[#a8999b] transition hover:text-[#7a6a6c]">
                        <x-icon name="eye" class="size-5" />
                    </button>
                </div>
            </div>

            <label class="flex cursor-pointer items-start gap-2.5 pt-1 text-sm">
                <input type="checkbox" name="remember" value="1" class="mt-0.5 size-4 shrink-0 accent-[#e3262b]" @checked(old('remember'))>
                <span>
                    Keep me logged in
                    <span class="block text-xs text-[#a8999b]">You'll set a 6-digit PIN for this device.</span>
                </span>
            </label>

            <button type="submit" class="{{ $button }} !mt-6">Log in</button>
        </form>
    @endif
</x-layouts.auth>

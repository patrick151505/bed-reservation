{{-- Unlock form, used by the lock overlay (app layout) and the full-page lock screen. --}}
@php
    $firstName = \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name;
    $field = $usesPin ? 'pin' : 'password';
@endphp

<div class="text-center">
    <div class="relative mx-auto mb-4 w-fit">
        <x-avatar :user="$user" size="size-16 text-lg" />
        <span class="absolute -bottom-1 -right-1 grid size-7 place-items-center rounded-full bg-[#e3262b] text-white ring-4 ring-[#fffbfa]">
            <x-icon name="lock" class="size-3.5" />
        </span>
    </div>
    <h2 class="text-xl font-semibold tracking-tight text-[#34292b] sm:text-2xl">Screen locked</h2>
    <p class="mt-2 text-sm text-[#7a6a6c]">
        Hi {{ $firstName }}, the screen locked after {{ $minutes }} {{ \Illuminate\Support\Str::plural('minute', $minutes) }} with no activity.
        {{ $usesPin ? 'Enter your 6-digit PIN to continue.' : 'Enter your password to continue.' }}
    </p>
</div>

<p data-lock-error @class(['mt-5 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-center text-sm text-[#c2485a]', 'hidden' => ! $errors->has($field)])>
    {{ $errors->first($field) }}
</p>

<form method="POST" action="{{ route('lock.unlock') }}" data-unlock-form class="mt-6 space-y-5">
    @csrf
    @if ($usesPin)
        <x-pin-input :autofocus="$autofocus ?? false" autosubmit label="PIN" />
    @else
        <div class="flex items-center gap-3 rounded-2xl border border-[#f0dfdf] bg-white px-2.5 py-2 transition focus-within:border-[#f2a6a8] focus-within:ring-4 focus-within:ring-[#fde3e3]">
            <span class="grid size-9 place-items-center rounded-xl bg-[#fde8e8] text-[#e3262b]"><x-icon name="lock" class="size-5" /></span>
            <input name="password" type="password" required autocomplete="current-password" placeholder="Enter your password" aria-label="Password"
                   @if ($autofocus ?? false) autofocus @endif data-lock-password
                   class="w-full bg-transparent py-1.5 text-sm text-[#34292b] outline-none placeholder:text-[#a8999b]">
        </div>
    @endif

    <button type="submit"
            class="w-full rounded-2xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3 text-[15px] font-medium text-white
                   shadow-[0_10px_24px_-10px_rgba(212,35,42,0.55)] transition hover:brightness-105 focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]">
        Unlock
    </button>
</form>

<form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
    @csrf
    <button type="submit" class="text-sm text-[#7a6a6c] hover:text-[#b81d22] hover:underline">Not {{ $firstName }}? Log out</button>
</form>

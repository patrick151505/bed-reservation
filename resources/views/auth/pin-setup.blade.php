<x-layouts.auth title="Set your PIN">
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-2xl bg-[#fde8e8] text-[#e3262b]">
            <x-icon name="lock" class="size-7" />
        </span>
        <h1 class="text-xl font-semibold tracking-tight text-[#34292b] sm:text-2xl">Set a 6-digit PIN</h1>
        <p class="mt-2 text-sm text-[#7a6a6c]">
            You chose <b>Keep me logged in</b>. Next time on this device, just enter this PIN instead of your password
            (for {{ $days }} days).
        </p>
    </div>

    @if ($errors->any())
        <div class="mt-6 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-center text-sm text-[#c2485a]">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('pin.store') }}" class="mt-8 space-y-6">
        @csrf
        <div>
            <p class="mb-2.5 text-center text-sm font-medium">New PIN</p>
            <x-pin-input name="pin" label="New PIN" autofocus />
        </div>
        <div>
            <p class="mb-2.5 text-center text-sm font-medium">Type it again</p>
            <x-pin-input name="pin_confirmation" label="Confirm PIN" />
        </div>

        <p class="text-center text-xs text-[#a8999b]">Avoid easy PINs like 111111 or 123456. After 5 wrong tries the PIN stops working and your password is needed.</p>

        <button type="submit"
                class="w-full rounded-2xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3.5 text-[15px] font-medium text-white
                       shadow-[0_10px_24px_-10px_rgba(212,35,42,0.55)] transition hover:brightness-105
                       focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]">
            Save PIN &amp; continue
        </button>
    </form>

    <form method="POST" action="{{ route('pin.skip') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm text-[#7a6a6c] hover:text-[#b81d22] hover:underline">Skip, don't remember this device</button>
    </form>
</x-layouts.auth>

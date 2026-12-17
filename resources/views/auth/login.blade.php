<x-layouts.auth :title="$device ? 'Enter PIN' : 'Log in'">
    @if ($device)
        {{-- Remembered device: only the 6-digit PIN is needed. --}}
        <div class="text-center">
            <x-avatar :user="$device->user" size="size-16 text-lg" class="mx-auto mb-4" />
            <h2 class="text-[28px] font-semibold tracking-tight text-[#34292b]">Welcome back, {{ \Illuminate\Support\Str::before($device->user->name, ' ') }}!</h2>
            <p class="mt-2 text-sm text-[#7a6a6c]">Enter your 6-digit PIN to log in.</p>
        </div>

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-[#f5c2c9] bg-[#fdf0f2] px-4 py-3 text-center text-sm text-[#c2485a]">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('pin.unlock') }}" class="mt-8 space-y-6">
            @csrf
            <x-pin-input autofocus autosubmit />

            <button type="submit"
                    class="w-full rounded-2xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3.5 text-[15px] font-medium text-white
                           shadow-[0_10px_24px_-10px_rgba(212,35,42,0.55)] transition hover:brightness-105
                           focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]">
                Log in
            </button>
        </form>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-sm">
            <a href="{{ route('login', ['password' => 1]) }}" class="font-medium text-[#b81d22] hover:underline">Use password instead</a>
            <span class="text-[#d9c8c9]">·</span>
            <form method="POST" action="{{ route('pin.forget') }}">
                @csrf
                <button type="submit" class="text-[#7a6a6c] hover:text-[#b81d22] hover:underline">Not {{ \Illuminate\Support\Str::before($device->user->name, ' ') }}? Forget this device</button>
            </form>
        </div>
    @else

        <div class="text-center">
            <h2 class="text-[28px] font-semibold tracking-tight text-[#34292b]">Log in to your account</h2>
            <p class="mt-2 text-sm text-[#7a6a6c]">We're happy to see you again!</p>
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
                <div class="flex items-center gap-3 rounded-2xl border border-[#f0dfdf] bg-white px-2.5 py-2 transition
                            focus-within:border-[#f2a6a8] focus-within:ring-4 focus-within:ring-[#fde3e3]">
                    <span class="grid size-9 place-items-center rounded-xl bg-[#fde8e8] text-[#e3262b]">
                        <x-icon name="mail" class="size-5" />
                    </span>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                           autocomplete="username" placeholder="Enter your email"
                           class="w-full bg-transparent py-1.5 text-sm outline-none placeholder:text-[#a8999b]">
                </div>
            </div>

            <div>
                <label for="password" class="mb-2 block text-sm font-medium">Password</label>
                <div class="flex items-center gap-3 rounded-2xl border border-[#f0dfdf] bg-white px-2.5 py-2 transition
                            focus-within:border-[#f2a6a8] focus-within:ring-4 focus-within:ring-[#fde3e3]">
                    <span class="grid size-9 place-items-center rounded-xl bg-[#fde8e8] text-[#e3262b]">
                        <x-icon name="lock" class="size-5" />
                    </span>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           placeholder="Enter your password"
                           class="w-full bg-transparent py-1.5 text-sm outline-none placeholder:text-[#a8999b]">
                    <button type="button" data-toggle-password="password" aria-label="Show password"
                            class="mr-1 text-[#a8999b] transition hover:text-[#7a6a6c]">
                        <x-icon name="eye" class="size-5" />
                    </button>
                </div>
            </div>

            <label class="flex w-fit cursor-pointer items-center gap-2 text-sm text-[#7a6a6c]">
                <input type="checkbox" name="remember" value="1" class="size-4 accent-[#e3262b]" @checked(old('remember'))>
                Keep me logged in
                <span class="text-xs text-[#a8999b]">(you'll set a 6-digit PIN)</span>
            </label>

            <button type="submit"
                    class="w-full rounded-2xl bg-gradient-to-b from-[#ef3b3f] to-[#d4232a] px-4 py-3.5 text-[15px] font-medium text-white
                           shadow-[0_10px_24px_-10px_rgba(212,35,42,0.55)] transition hover:brightness-105
                           focus:outline-none focus:ring-4 focus:ring-[#fbd5d6]">
                Log in
            </button>
        </form>

    @endif
</x-layouts.auth>

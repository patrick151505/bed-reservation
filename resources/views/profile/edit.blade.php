<x-layouts.app title="My Profile" breadcrumb="My Profile">
    <x-page-header title="My Profile" subtitle="Your name, email, photo and password" />

    <div class="grid max-w-5xl gap-6 lg:grid-cols-2">
        {{-- Profile --}}
        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card space-y-5" data-avatar-form>
            @csrf
            @method('PUT')
            <h2 class="font-semibold">Profile</h2>

            @if ($errors->profile->any())
                <ul class="list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                    @foreach ($errors->profile->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif

            <div class="flex items-center gap-5">
                <div class="relative">
                    <x-avatar :user="$user" size="size-20 text-xl" data-avatar-preview />
                    <img data-avatar-new alt="" class="absolute inset-0 hidden size-20 rounded-full object-cover">
                </div>
                <div class="space-y-2">
                    <label class="btn-secondary cursor-pointer px-4 py-2 text-sm">
                        <x-icon name="upload" class="size-4" /> {{ $user->avatar_path ? 'Change photo' : 'Upload photo' }}
                        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only" data-avatar-input>
                    </label>
                    <p class="text-xs text-muted">JPG, PNG or WebP · up to 2 MB</p>
                    @if ($user->avatar_path)
                        <label class="flex items-center gap-2 text-xs text-muted">
                            <input type="checkbox" name="remove_avatar" value="1" class="accent-coral"> Remove photo
                        </label>
                    @endif
                </div>
            </div>

            <x-form.input name="name" label="Full name" :value="old('name', $user->name)" required maxlength="100" />
            <x-form.input name="email" label="Email (used to log in)" type="email" :value="old('email', $user->email)" required />

            <button class="btn-primary">Save Profile</button>
        </form>

        {{-- Password --}}
        <form method="POST" action="{{ route('profile.password') }}" class="card space-y-5">
            @csrf
            @method('PUT')
            <div>
                <h2 class="font-semibold">Change Password</h2>
                <p class="mt-1 text-xs text-muted">At least 8 characters with letters and numbers. "Remember me" on other browsers will stop working.</p>
            </div>

            @if ($errors->password->any())
                <ul class="list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                    @foreach ($errors->password->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif

            @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
                <div>
                    <label for="{{ $field }}" class="mb-1.5 block text-sm font-medium">{{ $label }}</label>
                    <input id="{{ $field }}" type="password" name="{{ $field }}" required autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}"
                           @class(['input', 'border-coral' => $errors->password->has($field)])>
                </div>
            @endforeach

            <button class="btn-primary">Change Password</button>
        </form>

        @include('login-logs._recent', ['title' => 'Your recent sign-ins', 'logins' => $logins])

        {{-- Devices where "Keep me logged in" was ticked and a PIN was set --}}
        <div class="card lg:col-span-2">
            <h2 class="font-semibold">Devices with PIN</h2>
            <p class="mb-4 text-xs text-muted">These devices log in with your 6-digit PIN. Remove one you don't use or don't recognise; it will need your password next time. Changing your password removes the others.</p>
            @forelse ($devices as $device)
                <div class="flex flex-wrap items-center gap-3 border-t border-line py-3 first-of-type:border-t-0">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-panel text-muted"><x-icon name="lock" class="size-4" /></span>
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="font-medium">{{ $device->device() }}
                            @if ($device->id === $currentDevice)<x-badge color="green" class="ml-1">This device</x-badge>@endif
                        </p>
                        <p class="text-xs text-muted">
                            Last used {{ $device->last_used_at?->diffForHumans() ?? 'not yet' }} · {{ $device->ip }} ·
                            PIN works until {{ $device->expires_at->format('M d, Y') }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('pin.devices.destroy', $device) }}" onsubmit="return confirm('Remove this device? It will need your password next time.')">
                        @csrf @method('DELETE')
                        <button class="btn-secondary px-3 py-2 text-xs text-coral">Remove</button>
                    </form>
                </div>
            @empty
                <p class="rounded-xl bg-panel px-4 py-5 text-center text-sm text-muted">No devices yet. Tick <b>Keep me logged in</b> when you log in to set a PIN for that device.</p>
            @endforelse
        </div>
    </div>
    <p class="mt-4 text-xs text-muted">See a sign-in that wasn't you? Change your password now and tell an admin.</p>
</x-layouts.app>

{{-- Add / edit a user. $user; $isSelf locks the role and status of your own account. --}}
@php
    $isSelf = $user->exists && auth()->user()->is($user);
    $currentRole = old('role', $user->roleKey());
@endphp
@csrf

<div class="grid gap-5 md:grid-cols-2">
    <x-form.input name="name" label="Full name" :value="$user->name" required maxlength="255" placeholder="e.g. Maria Santos" autocomplete="off" />
    <x-form.input name="email" label="Email (used to log in)" type="email" :value="$user->email" required maxlength="255" placeholder="name@company.com" autocomplete="off" />
</div>

<div class="mt-8 border-t border-line pt-6">
    <h2 class="font-semibold">Role</h2>
    <p class="mb-4 text-xs text-muted">Decides which parts of the system this person can open.</p>
    @if ($isSelf)
        <input type="hidden" name="role" value="{{ $user->roleKey() }}">
        <p class="mb-3 rounded-xl bg-panel px-4 py-3 text-sm text-muted">This is your own account. Another admin has to change your role.</p>
    @endif
    <div class="grid gap-3 md:grid-cols-3">
        @foreach (\App\Models\User::ROLES as $key => [$label, $color, $description])
            <label @class(['group relative flex cursor-pointer flex-col rounded-2xl border-2 p-4 transition has-[:checked]:border-brand has-[:checked]:bg-brand/5',
                           'border-line hover:border-brand/40', 'pointer-events-none opacity-60' => $isSelf])>
                <input type="radio" name="role" value="{{ $key }}" class="peer sr-only" @checked($currentRole === $key) @disabled($isSelf)>
                <span class="flex items-center justify-between">
                    <x-badge :color="$color">{{ $label }}</x-badge>
                    <span class="grid size-5 place-items-center rounded-full border-2 border-line group-has-[:checked]:border-brand group-has-[:checked]:bg-brand">
                        <span class="size-1.5 rounded-full bg-white"></span>
                    </span>
                </span>
                <span class="mt-2.5 text-sm text-muted">{{ $description }}</span>
            </label>
        @endforeach
    </div>
    @error('role')<p class="mt-2 text-xs text-coral">{{ $message }}</p>@enderror
</div>

<div class="mt-8 border-t border-line pt-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="font-semibold">{{ $user->exists ? 'Reset password' : 'Password' }}</h2>
            <p class="text-xs text-muted">
                {{ $user->exists ? 'Leave empty to keep the current password. A new password signs them out of every device.' : 'At least 8 characters with letters and numbers. Give it to the person privately; they can change it in My Profile.' }}
            </p>
        </div>
        <button type="button" data-generate-password class="btn-secondary !px-3 !py-2 text-xs">
            <x-icon name="lock" class="size-4" /> Generate password
        </button>
    </div>
    <div class="mt-4 grid gap-5 md:grid-cols-2">
        <x-form.input name="password" :label="$user->exists ? 'New password' : 'Password'" type="password" autocomplete="new-password" data-password-field />
        <x-form.input name="password_confirmation" label="Repeat password" type="password" autocomplete="new-password" data-password-field />
    </div>
    <p data-generated-note class="mt-3 hidden rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
        Generated: <code data-generated-value class="select-all font-mono font-semibold"></code> · copy it now and give it to the person.
    </p>
</div>

<div class="mt-8 border-t border-line pt-6">
    @if ($isSelf)
        <input type="hidden" name="is_active" value="1">
        <p class="text-sm text-muted">Your account is active. You cannot deactivate yourself.</p>
    @else
        <x-form.toggle name="is_active" label="Active" :checked="$user->is_active ?? true"
                       hint="Inactive users cannot log in and are signed out at once. Their history (quotes, dispatches, payments) is kept." />
    @endif
</div>

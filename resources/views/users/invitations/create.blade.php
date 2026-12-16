<x-layouts.app title="Invite User" breadcrumb="Users">
    <x-page-header title="Invite by link" subtitle="No email is sent. You get a link to copy and send yourself (Messenger, Viber, SMS…). The person opens it and sets their own password." />

    <form method="POST" action="{{ route('invitations.store') }}" class="card max-w-4xl">
        @csrf
        <div class="grid gap-5 md:grid-cols-2">
            <x-form.input name="email" label="Their email (used to log in)" type="email" required maxlength="255" placeholder="name@company.com" autocomplete="off" />
            <x-form.input name="name" label="Name (optional)" maxlength="255" placeholder="e.g. Maria Santos" autocomplete="off" hint="They can change it when they sign up." />
        </div>

        <div class="mt-8 border-t border-line pt-6">
            <h2 class="font-semibold">Role</h2>
            <p class="mb-4 text-xs text-muted">Decides which parts of the system this person can open.</p>
            <div class="grid gap-3 md:grid-cols-3">
                @foreach (\App\Models\User::ROLES as $key => [$label, $color, $description])
                    <label class="group relative flex cursor-pointer flex-col rounded-2xl border-2 border-line p-4 transition hover:border-brand/40 has-[:checked]:border-brand has-[:checked]:bg-brand/5">
                        <input type="radio" name="role" value="{{ $key }}" class="peer sr-only" @checked(old('role', 'staff') === $key)>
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
            <h2 class="font-semibold">Link works for</h2>
            <p class="mb-4 text-xs text-muted">After that, or once it is used, the link stops working. You can make a new one any time.</p>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Http\Controllers\UserInvitationController::DAYS as $value => $label)
                    <label class="cursor-pointer rounded-xl border-2 border-line px-4 py-2 text-sm font-medium transition hover:border-brand/40 has-[:checked]:border-brand has-[:checked]:bg-brand/5 has-[:checked]:text-brand-dark">
                        <input type="radio" name="days" value="{{ $value }}" class="sr-only" @checked((int) old('days', $days) === $value)> {{ $label }}
                    </label>
                @endforeach
            </div>
            @error('days')<p class="mt-2 text-xs text-coral">{{ $message }}</p>@enderror
        </div>

        <div class="mt-8 flex flex-wrap gap-3">
            <button type="submit" class="btn-primary"><x-icon name="link" class="size-4" /> Create invite link</button>
            <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

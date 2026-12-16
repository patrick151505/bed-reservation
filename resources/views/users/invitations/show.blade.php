@php
    $usable = $invite->isUsable();
    $who = $invite->name ?: $invite->email;
    $message = "Hi".($invite->name ? " {$invite->name}" : '').", you're invited to the IKF Bed Reservation System as {$invite->roleLabel()}.\n"
        ."Open this link to set your password (works until {$invite->expires_at->format('M j, Y g:i A')}, one time only):\n"
        .($usable ? $invite->link() : '')."\n"
        ."Log in with: {$invite->email}";
@endphp
<x-layouts.app title="Invite link" breadcrumb="Users">
    <x-page-header title="Invite link" :subtitle="'For '.$who">
        <x-slot:actions>
            <a href="{{ route('users.index') }}" class="btn-secondary">Back to Users</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid items-start gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="card">
            @if ($invite->accepted_at)
                <div class="rounded-xl bg-emerald-50 px-4 py-4 text-sm text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                    Used {{ $invite->accepted_at->format('M j, Y g:i A') }}.
                    @if ($invite->user)
                        <a href="{{ route('users.edit', $invite->user) }}" class="font-semibold underline">{{ $invite->user->name }}</a> now has an account.
                    @endif
                </div>
            @elseif (! $usable)
                <div class="rounded-xl bg-amber-50 px-4 py-4 text-sm text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">
                    This link expired {{ $invite->expires_at->diffForHumans() }}. Make a new link to invite {{ $who }} again.
                </div>
            @else
                <h2 class="font-semibold">1. Copy the link</h2>
                <p class="mb-3 text-xs text-muted">Anyone with this link can create this account, so send it only to {{ $who }}.</p>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="invite-link" type="text" readonly value="{{ $invite->link() }}" class="input min-w-0 flex-1 font-mono !text-xs" onclick="this.select()">
                    <button type="button" data-copy="#invite-link" class="btn-primary shrink-0">
                        <x-icon name="clipboard" class="size-4" /> <span data-copy-label>Copy link</span>
                    </button>
                </div>

                <h2 class="mt-8 font-semibold">2. Or copy a ready message</h2>
                <p class="mb-3 text-xs text-muted">Paste it in Messenger, Viber, WhatsApp or SMS.</p>
                <textarea id="invite-message" readonly rows="6" class="input resize-none !text-sm" onclick="this.select()">{{ $message }}</textarea>
                <button type="button" data-copy="#invite-message" class="btn-secondary mt-3">
                    <x-icon name="clipboard" class="size-4" /> <span data-copy-label>Copy message</span>
                </button>
            @endif
        </div>

        <aside class="card space-y-4 text-sm">
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Email (login)</p>
                <p class="font-medium [overflow-wrap:anywhere]">{{ $invite->email }}</p>
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Role</p>
                <x-badge :color="$invite->roleColor()">{{ $invite->roleLabel() }}</x-badge>
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Status</p>
                @if ($invite->accepted_at)
                    <x-badge color="green">Used</x-badge>
                @elseif ($usable)
                    <x-badge color="cyan">Waiting</x-badge>
                    <span class="mt-1 block text-xs text-muted">Expires {{ $invite->expires_at->format('M j, Y g:i A') }} ({{ $invite->expires_at->diffForHumans() }})</span>
                @else
                    <x-badge color="amber">Expired</x-badge>
                @endif
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Invited by</p>
                <p>{{ $invite->inviter?->name ?? '—' }} · {{ $invite->created_at->format('M j, Y') }}</p>
            </div>

            @unless ($invite->accepted_at)
                <div class="flex flex-wrap gap-2 border-t border-line pt-4">
                    <form method="POST" action="{{ route('invitations.renew', $invite) }}"
                          onsubmit="return confirm('Make a new link? The current link will stop working.')">
                        @csrf
                        <button type="submit" class="btn-secondary !px-4 !py-2 text-xs">New link</button>
                    </form>
                    <form method="POST" action="{{ route('invitations.destroy', $invite) }}"
                          onsubmit="return confirm('Cancel this invite? The link will stop working.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn-danger !px-4 !py-2 text-xs">Cancel invite</button>
                    </form>
                </div>
            @endunless
        </aside>
    </div>
</x-layouts.app>

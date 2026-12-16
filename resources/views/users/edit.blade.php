<x-layouts.app :title="'Edit '.$user->name" breadcrumb="Users">
    <x-page-header :title="$user->name" :subtitle="$user->email">
        <x-slot:actions>
            <x-badge :color="$user->roleColor()" class="text-sm">{{ $user->roleLabel() }}</x-badge>
            @unless ($user->is_active)<x-badge color="gray" class="text-sm">Inactive</x-badge>@endunless
        </x-slot:actions>
    </x-page-header>

    <div class="grid items-start gap-6 xl:grid-cols-[1fr_20rem]">
        <form method="POST" action="{{ route('users.update', $user) }}" class="card">
            @method('PUT')
            @include('users._form')

            <div class="mt-8 flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>

        <aside class="card space-y-4 text-sm">
            <div class="flex items-center gap-3">
                <x-avatar :user="$user" />
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $user->name }}</p>
                    <p class="truncate text-xs text-muted">{{ $user->email }}</p>
                </div>
            </div>
            <div class="space-y-2 border-t border-line pt-4">
                <div class="flex justify-between gap-3"><span class="text-muted">Last login</span><span class="text-right">{{ $user->last_login_at?->format('M d, Y g:i A') ?? 'Never' }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-muted">Added</span><span>{{ $user->created_at?->format('M d, Y') ?? '—' }}</span></div>
            </div>
            <div class="space-y-2 border-t border-line pt-4">
                <p class="text-xs font-medium uppercase tracking-wide text-muted">Activity</p>
                @foreach (['quotations' => 'Quotations created', 'accepted' => 'Bookings accepted', 'movements' => 'Dispatches & returns', 'payments' => 'Payments recorded'] as $key => $label)
                    <div class="flex justify-between gap-3"><span class="text-muted">{{ $label }}</span><span class="font-medium tabular-nums">{{ number_format($activity[$key]) }}</span></div>
                @endforeach
            </div>
            <p class="border-t border-line pt-4 text-xs text-muted">Users are deactivated instead of deleted, so this history stays linked to them.</p>
        </aside>
    </div>
    <div class="mt-6 xl:max-w-[calc(100%-21.5rem)]">
        @include('login-logs._recent', ['title' => 'Recent sign-ins', 'logins' => $logins, 'moreUrl' => route('login-logs.index', ['user' => $user->id])])
    </div>
</x-layouts.app>

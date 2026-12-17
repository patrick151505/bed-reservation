<x-layouts.app title="Users" breadcrumb="Users">
    <x-page-header title="Users" subtitle="Who can log in, and what each person can do">
        <x-slot:actions>
            <a href="{{ route('invitations.create') }}" class="btn-secondary"><x-icon name="link" class="size-4" /> Invite by link</a>
            <a href="{{ route('users.create') }}" class="btn-primary">+ Add User</a>
        </x-slot:actions>
    </x-page-header>

    {{-- One card per role: how many active, and what the role may do --}}
    <div class="mb-6 grid grid-cols-3 gap-2.5 sm:gap-4">
        @foreach (\App\Models\User::ROLES as $key => [$label, $color, $description])
            @php $c = $counts[$key] ?? null; @endphp
            <a href="{{ route('users.index', ['role' => $role === $key ? null : $key]) }}"
               @class(['card block !p-3.5 transition hover:-translate-y-0.5 sm:!p-5', 'ring-2 ring-brand' => $role === $key])>
                <div class="flex flex-col-reverse items-start gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <x-badge :color="$color">{{ $label }}</x-badge>
                    <span class="text-xl font-semibold tabular-nums sm:text-2xl">{{ (int) ($c->active ?? 0) }}</span>
                </div>
                <p class="mt-2 hidden text-xs text-muted sm:block">{{ $description }}</p>
                @if (($c->total ?? 0) > ($c->active ?? 0))
                    <p class="mt-1 text-[11px] text-muted sm:text-xs">+ {{ $c->total - $c->active }} inactive</p>
                @endif
            </a>
        @endforeach
    </div>

    {{-- Invite links not used yet --}}
    @if ($invites->total() > 0)
        <div class="card mb-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold">Pending invites <span class="text-muted">({{ number_format($invites->total()) }})</span></h2>
                    <p class="text-xs text-muted">Links sent but not used yet. Open one to copy the link again, make a new link, or cancel it.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Invited</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Invited by</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invites as $inv)
                            <tr>
                                <td>
                                    <p class="font-medium [overflow-wrap:anywhere]">{{ $inv->name ?: $inv->email }}</p>
                                    @if ($inv->name)<p class="text-xs text-muted [overflow-wrap:anywhere]">{{ $inv->email }}</p>@endif
                                </td>
                                <td><x-badge :color="$inv->roleColor()">{{ $inv->roleLabel() }}</x-badge></td>
                                <td class="whitespace-nowrap">
                                    @if ($inv->isUsable())
                                        <x-badge color="cyan">Waiting</x-badge>
                                        <span class="block text-xs text-muted">expires {{ $inv->expires_at->diffForHumans() }}</span>
                                    @else
                                        <x-badge color="amber">Expired</x-badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-muted">{{ $inv->inviter?->name ?? '—' }} · {{ $inv->created_at->format('M d') }}</td>
                                <td class="text-right">
                                    <a href="{{ route('invitations.show', $inv) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                        <x-icon name="link" class="size-4" /> {{ $inv->isUsable() ? 'Copy link' : 'Renew' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($invites->total() > 10)
                <x-pagination :paginator="$invites" label="invites" />
            @endif
        </div>
    @endif

    <div class="card">
        <form method="GET" class="mb-5 flex flex-wrap items-center gap-3">
            <div class="relative">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search name or email…"
                       class="w-full sm:w-64 rounded-xl border border-line bg-surface py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-brand focus:ring-4 focus:ring-brand/15">
            </div>
            <select name="role" class="input !w-full sm:!w-40 !py-2.5" onchange="this.form.requestSubmit()">
                <option value="">All roles</option>
                @foreach (\App\Models\User::ROLES as $key => [$label])
                    <option value="{{ $key }}" @selected($role === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" class="input !w-full sm:!w-36 !py-2.5" onchange="this.form.requestSubmit()">
                <option value="">Any status</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="inactive" @selected($status === 'inactive')>Inactive</option>
            </select>
            @if ($search !== '' || $role || $status)
                <a href="{{ route('users.index') }}" class="text-sm text-muted hover:text-ink">Clear</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Last login</th>
                        <th>Added</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $u)
                        <tr @class(['opacity-60' => ! $u->is_active])>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$u" />
                                    <div class="min-w-0">
                                        <p class="font-medium">
                                            {{ $u->name }}
                                            @if (auth()->user()->is($u))<span class="ml-1 text-xs font-normal text-muted">(you)</span>@endif
                                        </p>
                                        <p class="truncate text-xs text-muted">{{ $u->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td><x-badge :color="$u->roleColor()">{{ $u->roleLabel() }}</x-badge></td>
                            <td>
                                @if ($u->is_active)
                                    <x-badge color="green">Active</x-badge>
                                @else
                                    <x-badge color="gray">Inactive</x-badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($u->last_login_at)
                                    {{ $u->last_login_at->format('M d, Y') }}
                                    <span class="block text-xs text-muted">{{ $u->last_login_at->diffForHumans() }}</span>
                                @else
                                    <span class="text-muted">Never</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-muted">{{ $u->created_at?->format('M d, Y') }}</td>
                            <td class="text-right">
                                <a href="{{ route('users.edit', $u) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                    <x-icon name="pencil" class="size-4" /> Edit
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12 text-center text-muted">No users match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$users" label="users" />
    </div>
</x-layouts.app>

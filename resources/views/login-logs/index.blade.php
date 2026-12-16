<x-layouts.app title="Login Logs" breadcrumb="Login Logs">
    <x-page-header title="Login Logs" subtitle="Every sign-in, failed attempt and lockout, with the address and device it came from">
        <x-slot:actions>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null, 'per_page' => null]) }}" class="btn-secondary">
                <x-icon name="download" class="size-4" /> Export CSV
            </a>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="Sign-ins · 24h" :value="number_format($summary['signins'])" tone="text-emerald-600 dark:text-emerald-300" />
        <x-stat label="Failed logins · 24h" :value="number_format($summary['failed'])" :tone="$summary['failed'] ? 'text-coral' : 'text-ink'" />
        <x-stat label="Lockouts · 24h" :value="number_format($summary['locked'])" :tone="$summary['locked'] ? 'text-coral' : 'text-ink'" />
        <x-stat label="Rate limited · 24h" :value="number_format($summary['throttled'])" :tone="$summary['throttled'] ? 'text-amber-600 dark:text-peach' : 'text-ink'" />
        <x-stat label="Addresses · 24h" :value="number_format($summary['ips'])" hint="Different IP addresses" />
    </div>

    <div class="grid items-start gap-6 2xl:grid-cols-[1fr_20rem]">
        <div class="card min-w-0">
            <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">Event</span>
                    <select name="event" class="input !w-full sm:!w-48 !py-2.5" onchange="this.form.requestSubmit()">
                        <option value="">All events</option>
                        <option value="problems" @selected($filters['event'] === 'problems')>Problems only</option>
                        @foreach (\App\Models\LoginLog::EVENTS as $key => [$label])
                            <option value="{{ $key }}" @selected($filters['event'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">User</span>
                    <select name="user" class="input !w-full sm:!w-44 !py-2.5" onchange="this.form.requestSubmit()">
                        <option value="">Anyone</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected($filters['user'] === $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">Email or IP</span>
                    <input type="search" name="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="e.g. 192.168. or name@" class="input !w-full sm:!w-48 !py-2.5">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">From</span>
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="input !w-full sm:!w-40 !py-2.5">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">To</span>
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="input !w-full sm:!w-40 !py-2.5">
                </label>
                <button type="submit" class="btn-primary !py-2.5">Apply</button>
                @if (array_filter($filters))
                    <a href="{{ route('login-logs.index') }}" class="pb-2.5 text-sm text-muted hover:text-ink">Clear</a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Event</th>
                            <th>User / email</th>
                            <th>IP address</th>
                            <th>Device</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td class="whitespace-nowrap">
                                    {{ $log->created_at->format('M d, Y g:i:s A') }}
                                    <span class="block text-xs text-muted">{{ $log->created_at->diffForHumans() }}</span>
                                </td>
                                <td class="whitespace-nowrap"><x-badge :color="$log->color()">{{ $log->label() }}</x-badge></td>
                                <td>
                                    @if ($log->user)
                                        <a href="{{ route('users.edit', $log->user) }}" class="font-medium hover:text-brand-dark">{{ $log->user->name }}</a>
                                    @else
                                        <span class="text-muted">Unknown account</span>
                                    @endif
                                    <span class="block max-w-56 truncate text-xs text-muted" title="{{ $log->email }}">{{ $log->email }}</span>
                                </td>
                                <td class="whitespace-nowrap font-mono text-sm">
                                    <a href="{{ route('login-logs.index', ['search' => $log->ip]) }}" class="hover:text-brand-dark" title="Show everything from this address">{{ $log->ip ?? '—' }}</a>
                                </td>
                                <td class="whitespace-nowrap text-sm" title="{{ $log->user_agent }}">{{ $log->device() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-12 text-center text-muted">No sign-in activity matches.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$logs" label="entries" />
        </div>

        <aside class="grid items-start gap-6 md:grid-cols-2 2xl:grid-cols-1">
            <div class="card">
                <h2 class="font-semibold">Watch these addresses</h2>
                <p class="mb-4 text-xs text-muted">3 or more failed / blocked attempts in the last 24 hours</p>
                @forelse ($suspicious as $row)
                    <a href="{{ route('login-logs.index', ['search' => $row->ip, 'event' => 'problems']) }}" class="mb-2 flex items-center justify-between gap-3 rounded-xl bg-coral/5 px-3 py-2.5 transition hover:bg-coral/10">
                        <span class="min-w-0">
                            <span class="block font-mono text-sm">{{ $row->ip }}</span>
                            <span class="block text-xs text-muted">{{ $row->emails }} {{ Str::plural('email', $row->emails) }} tried · last {{ \Illuminate\Support\Carbon::parse($row->last_at)->diffForHumans() }}</span>
                        </span>
                        <span class="text-lg font-semibold text-coral tabular-nums">{{ $row->n }}</span>
                    </a>
                @empty
                    <p class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">Nothing suspicious.</p>
                @endforelse
            </div>

            <div class="card text-sm">
                <h2 class="font-semibold">Protection in place</h2>
                <p class="mb-3 text-xs text-muted">Rate limits (set in config/security.php)</p>
                <ul class="space-y-2.5">
                    <li class="flex gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 text-muted" /><span><b>{{ $limits['login']['per_account'] }}</b> wrong passwords for one email from one address → locked for {{ $limits['login']['account_decay'] }} seconds</span></li>
                    <li class="flex gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 text-muted" /><span><b>{{ $limits['login']['per_ip'] }}</b> failed logins from one address → locked for {{ $limits['login']['ip_decay'] / 60 }} minutes</span></li>
                    <li class="flex gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 text-muted" /><span><b>{{ $limits['limits']['requests_per_minute'] }}</b> pages and <b>{{ $limits['limits']['writes_per_minute'] }}</b> saves per minute per user</span></li>
                    <li class="flex gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 text-muted" /><span><b>{{ $limits['limits']['exports_per_minute'] }}</b> CSV exports per minute per user</span></li>
                    <li class="flex gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 text-muted" /><span><b>{{ $limits['limits']['password_changes'] }}</b> password-change attempts per 10 minutes</span></li>
                </ul>
                <p class="mt-4 border-t border-line pt-3 text-xs text-muted">Entries are kept for {{ $limits['login_log_days'] }} days.</p>
            </div>
        </aside>
    </div>
</x-layouts.app>

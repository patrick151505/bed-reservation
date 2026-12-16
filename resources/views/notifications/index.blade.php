<x-layouts.app title="Notifications" breadcrumb="Notifications">
    
    <x-page-header title="Notifications" subtitle="Dispatches, returns and quotations that need attention. Change what shows here in Settings.">
        <x-slot:actions>
            @if ($unread)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="btn-secondary">Mark all read</button>
                </form>
            @endif
            @can('admin')<a href="{{ route('settings.edit') }}" class="btn-secondary"><x-icon name="cog" class="size-4" /> Settings</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        <div class="mb-5 flex flex-wrap gap-2">
            <a href="{{ route('notifications.index') }}" @class(['rounded-full px-4 py-1.5 text-sm transition', 'bg-brand text-white' => ! $type, 'bg-panel text-muted hover:text-ink' => $type])>
                All <span class="opacity-75">{{ $counts->sum() }}</span>
            </a>
            @foreach (\App\Services\Notifications::TYPES as $key => [$label])
                @continue(! $counts->has($key))
                <a href="{{ route('notifications.index', ['type' => $key]) }}" @class(['rounded-full px-4 py-1.5 text-sm transition', 'bg-brand text-white' => $type === $key, 'bg-panel text-muted hover:text-ink' => $type !== $key])>
                    {{ $label }} <span class="opacity-75">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </div>

        <ul class="space-y-2">
            @forelse ($items as $note)
                @php [$toneClass, $toneIcon] = \App\Services\Notifications::TONES[$note['tone']] ?? \App\Services\Notifications::TONES['cyan']; @endphp
                <li>
                    <a href="{{ route('notifications.open', $note['key']) }}" @class(['flex items-center gap-4 rounded-xl border px-4 py-3 transition hover:border-brand',
                        'border-brand/30 bg-brand/5' => ! $note['read'], 'border-line' => $note['read']])>
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $toneClass }}"><x-icon :name="$toneIcon" class="size-5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2 font-medium">
                                {{ $note['title'] }}
                                @unless ($note['read'])<x-badge color="red">New</x-badge>@endunless
                            </span>
                            <span class="block truncate text-sm text-muted">{{ $note['body'] }}</span>
                        </span>
                        <span class="hidden shrink-0 text-xs text-muted sm:block">{{ $note['date']->format('D, M j') }}</span>
                    </a>
                </li>
            @empty
                <li class="rounded-xl bg-panel py-12 text-center text-sm text-muted">Nothing needs attention right now.</li>
            @endforelse
        </ul>
        <x-pagination :paginator="$items" label="notifications" />
    </div>
</x-layouts.app>

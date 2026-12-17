@php
    $noteList = app(\App\Services\Notifications::class)->for(auth()->user());
    $noteUnread = $noteList->where('read', false)->count();
@endphp

<details class="relative" data-bell>
    <summary class="relative grid size-9 cursor-pointer list-none place-items-center text-muted transition hover:text-ink [&::-webkit-details-marker]:hidden" title="Notifications">
        <x-icon name="bell" class="size-6" />
        @if ($noteUnread)
            <span class="absolute -right-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-coral px-1 text-[9px] font-semibold text-white">{{ $noteUnread > 99 ? '99+' : $noteUnread }}</span>
        @endif
    </summary>

    <div class="absolute right-0 z-40 mt-3 w-[22rem] max-w-[90vw] overflow-hidden rounded-2xl border border-line bg-surface shadow-[var(--shadow-soft)]">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <p class="font-semibold">Notifications</p>
            @if ($noteUnread)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="text-xs font-medium text-brand-dark hover:underline">Mark all read</button>
                </form>
            @endif
        </div>

        <ul class="max-h-96 overflow-y-auto">
            @forelse ($noteList->take(8) as $note)
                @php [$toneClass, $toneIcon] = \App\Services\Notifications::TONES[$note['tone']] ?? \App\Services\Notifications::TONES['cyan']; @endphp
                <li>
                    <a href="{{ route('notifications.open', $note['key']) }}" @class(['flex gap-3 px-4 py-3 transition hover:bg-panel', 'bg-brand/5' => ! $note['read']])>
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl {{ $toneClass }}"><x-icon :name="$toneIcon" class="size-4" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2 text-sm font-medium">
                                {{ $note['title'] }}
                                @unless ($note['read'])<span class="size-1.5 shrink-0 rounded-full bg-coral"></span>@endunless
                            </span>
                            <span class="block truncate text-xs text-muted">{{ $note['body'] }}</span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-muted">You're all caught up.</li>
            @endforelse
        </ul>

        <div class="flex items-center justify-between border-t border-line px-4 py-2.5 text-xs">
            <a href="{{ route('notifications.index') }}" class="font-medium text-brand-dark hover:underline">View all{{ $noteList->count() > 8 ? ' ('.$noteList->count().')' : '' }}</a>
            @can('admin')<a href="{{ route('settings.edit') }}" class="text-muted hover:text-ink">Settings</a>@endcan
        </div>
    </div>
</details>

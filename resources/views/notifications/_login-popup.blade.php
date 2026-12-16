{{-- Shown once right after login (also after a "Remember me" login): what needs attention today. --}}
@php
    $popupItems = app(\App\Services\Notifications::class)->for(auth()->user());
    $popupUrgent = $popupItems->where('tone', 'red')->count();
@endphp

<div data-modal class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="attention-title">
    <div data-modal-close class="absolute inset-0 bg-ink/40 backdrop-blur-[2px]"></div>

    <div class="relative w-full max-w-lg overflow-hidden rounded-3xl bg-surface shadow-[var(--shadow-soft)]">
        <div class="flex items-start gap-4 border-b border-line px-6 py-5">
            <div @class(['grid size-12 shrink-0 place-items-center rounded-2xl',
                         'bg-coral/15 text-coral' => $popupUrgent, 'bg-brand/15 text-brand-dark' => ! $popupUrgent && $popupItems->isNotEmpty(),
                         'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300' => $popupItems->isEmpty()])>
                <x-icon name="bell" class="size-6" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-muted">Welcome back, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }} · {{ now()->format('l, M j') }}</p>
                <h2 id="attention-title" class="text-lg font-semibold">
                    @if ($popupItems->isEmpty())
                        All clear today
                    @else
                        {{ $popupItems->count() }} {{ \Illuminate\Support\Str::plural('thing', $popupItems->count()) }} need{{ $popupItems->count() === 1 ? 's' : '' }} your attention
                    @endif
                </h2>
                @if ($popupUrgent)
                    <p class="text-sm text-coral">{{ $popupUrgent }} urgent (late or overbooked)</p>
                @endif
            </div>
            <button type="button" data-modal-close class="text-2xl leading-none text-muted hover:text-ink" aria-label="Close">&times;</button>
        </div>

        @if ($popupItems->isEmpty())
            <p class="px-6 py-8 text-center text-sm text-muted">No dispatches, returns or quotations need action right now.</p>
        @else
            <ul class="max-h-[50vh] space-y-2 overflow-y-auto px-6 py-4">
                @foreach ($popupItems->take(8) as $note)
                    @php [$toneClass, $toneIcon] = \App\Services\Notifications::TONES[$note['tone']] ?? \App\Services\Notifications::TONES['cyan']; @endphp
                    <li>
                        <a href="{{ route('notifications.open', $note['key']) }}" class="flex items-center gap-3 rounded-xl bg-panel px-3 py-2.5 transition hover:bg-brand/5">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg {{ $toneClass }}"><x-icon :name="$toneIcon" class="size-4" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{ $note['title'] }}</span>
                                <span class="block truncate text-xs text-muted">{{ $note['body'] }}</span>
                            </span>
                            <span class="shrink-0 text-xs text-muted">{{ $note['date']->format('M j') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($popupItems->count() > 8)
                <p class="px-6 text-xs text-muted">+ {{ $popupItems->count() - 8 }} more</p>
            @endif
        @endif

        <div class="flex items-center justify-between gap-3 border-t border-line px-6 py-4">
            @can('admin')<a href="{{ route('settings.edit') }}" class="text-xs text-muted hover:text-ink">Notification settings</a>@endcan
            <div class="flex gap-2">
                @if ($popupItems->isNotEmpty())
                    <a href="{{ route('notifications.index') }}" class="btn-secondary px-4 py-2 text-sm">View all</a>
                @endif
                <button type="button" data-modal-close class="btn-primary px-5 py-2 text-sm" autofocus>Got it</button>
            </div>
        </div>
    </div>
</div>

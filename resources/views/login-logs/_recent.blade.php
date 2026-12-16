{{-- Recent sign-in activity for one user. $logins (LoginLog collection), $title, $moreUrl (optional) --}}
<div class="card">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 class="font-semibold">{{ $title }}</h2>
        @isset($moreUrl)<a href="{{ $moreUrl }}" class="text-xs font-medium text-brand-dark hover:underline dark:text-brand">View all →</a>@endisset
    </div>
    @forelse ($logins as $log)
        <div class="flex items-start justify-between gap-3 border-b border-line py-2.5 text-sm last:border-0">
            <div class="min-w-0">
                <x-badge :color="$log->color()">{{ $log->label() }}</x-badge>
                <p class="mt-1 truncate text-xs text-muted">{{ $log->device() }} · <span class="font-mono">{{ $log->ip }}</span></p>
            </div>
            <span class="shrink-0 text-right text-xs text-muted" title="{{ $log->created_at->format('M d, Y g:i:s A') }}">{{ $log->created_at->diffForHumans() }}</span>
        </div>
    @empty
        <p class="py-4 text-center text-sm text-muted">No sign-in activity yet.</p>
    @endforelse
</div>

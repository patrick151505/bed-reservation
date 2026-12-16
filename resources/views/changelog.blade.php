@php use App\Http\Controllers\ChangelogController as Changelog; @endphp
<x-layouts.app title="What's New" breadcrumb="What's New">
    <x-page-header title="What's New" :subtitle="'Updates to the IKF Bed Reservation System · you are on version '.$latest" />

    <div data-changelog data-version="{{ $latest }}" class="grid items-start gap-6 lg:grid-cols-[15rem_1fr]">
        {{-- Version timeline --}}
        <aside class="card !p-5 max-lg:hidden lg:sticky lg:top-6">
            <p class="mb-4 text-xs font-medium uppercase tracking-wide text-muted">Versions</p>
            <ol class="relative ml-1.5 space-y-1 border-l border-line">
                @foreach ($timeline as $i => $r)
                    @php
                        $page = $pageOf[$r['version']] ?? null;
                        $href = $page ? request()->fullUrlWithQuery(['page' => $page > 1 ? $page : null]).'#'.Changelog::anchor($r['version']) : null;
                    @endphp
                    <li class="relative pl-5">
                        <span @class(['absolute -left-[5px] top-3 size-2.5 rounded-full ring-4 ring-surface',
                                      'bg-brand' => $i === 0, 'bg-line' => $i > 0])></span>
                        <a @if ($href) href="{{ $href }}" @endif
                           @class(['block rounded-lg px-2 py-1.5 transition', 'hover:bg-panel' => $href, 'opacity-40' => ! $href])>
                            <span class="flex items-center gap-2">
                                <span class="font-mono text-sm font-semibold {{ $i === 0 ? 'text-brand-dark dark:text-brand' : '' }}">v{{ $r['version'] }}</span>
                                @if ($i === 0)<x-badge color="green">Latest</x-badge>@endif
                            </span>
                            <span class="block truncate text-xs text-muted">{{ $r['title'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </aside>

        <div class="min-w-0 space-y-5">
            {{-- Filters --}}
            <form method="GET" class="card flex flex-wrap items-center gap-3 !py-4">
                <nav class="flex flex-wrap gap-1 rounded-xl bg-panel p-1 text-sm">
                    @foreach (['' => ['All', null, $total]] + collect($types)->map(fn ($t, $k) => [$t[0], $t[1], $counts[$k] ?? 0])->all() as $key => [$label, $color, $n])
                        <a href="{{ route('changelog', array_filter(['type' => $key, 'search' => $search])) }}"
                           @class(['inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 font-medium transition',
                                   'bg-surface text-ink shadow-sm' => ($type ?? '') === $key, 'text-muted hover:text-ink' => ($type ?? '') !== $key])>
                            {{ $label }} <span class="rounded-full bg-ink/5 px-1.5 text-xs tabular-nums dark:bg-white/10">{{ $n }}</span>
                        </a>
                    @endforeach
                </nav>
                @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                <div class="relative ml-auto">
                    <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
                    <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search updates…"
                           class="w-full sm:w-64 rounded-xl border border-line bg-surface py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-brand focus:ring-4 focus:ring-brand/15">
                </div>
                @if ($filtering)
                    <a href="{{ route('changelog') }}" class="text-sm text-muted hover:text-ink">Clear</a>
                @endif
            </form>

            {{-- Releases --}}
            @forelse ($releases as $i => $release)
                @php
                    $isLatest = $release['version'] === $latest;
                    $grouped = collect($release['changes'])->groupBy(fn ($c) => $c[0]);
                    $open = $filtering || ($releases->currentPage() === 1 && $loop->first);
                @endphp
                <details id="{{ Changelog::anchor($release['version']) }}" @if ($open) open @endif
                         class="card group/rel scroll-mt-6 !p-0 [&[open]_.rel-chevron]:rotate-90">
                    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-4 gap-y-2 px-4 py-4 sm:px-6 sm:py-5 [&::-webkit-details-marker]:hidden">
                        <span @class(['grid size-11 shrink-0 place-items-center rounded-2xl',
                                      'bg-brand text-white' => $isLatest, 'bg-brand/10 text-brand-dark dark:text-brand' => ! $isLatest])>
                            <x-icon name="{{ $isLatest ? 'bell' : 'document' }}" class="size-5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-semibold text-brand-dark dark:text-brand">v{{ $release['version'] }}</span>
                                <span class="font-semibold">{{ $release['title'] }}</span>
                                @if ($isLatest)<x-badge color="green">Latest</x-badge>@endif
                            </span>
                            <span class="mt-0.5 block text-xs text-muted">
                                {{ \Illuminate\Support\Carbon::parse($release['date'])->format('F j, Y') }}
                                · {{ \Illuminate\Support\Carbon::parse($release['date'])->diffForHumans() }}
                            </span>
                        </span>
                        <span class="order-last flex basis-full flex-wrap items-center gap-1.5 pl-15 sm:order-none sm:basis-auto sm:pl-0">
                            @foreach ($types as $key => [$label, $color])
                                @if ($grouped->has($key))
                                    <x-badge :color="$color">{{ $grouped[$key]->count() }} {{ strtolower($label) }}</x-badge>
                                @endif
                            @endforeach
                        </span>
                        <svg class="rel-chevron size-5 shrink-0 text-muted transition-transform" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                    </summary>

                    <div @class(['grid gap-x-8 gap-y-6 border-t border-line px-4 py-5 sm:px-6', 'xl:grid-cols-2' => $grouped->count() > 1])>
                        @foreach ($types as $key => [$label, $color, $icon])
                            @if ($grouped->has($key))
                                <section @class(['xl:col-span-2' => $grouped->count() > 1 && $key === 'new' && $grouped[$key]->count() > 4])>
                                    <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                                        <x-badge :color="$color">{{ $label }}</x-badge>
                                    </h3>
                                    <ul @class(['space-y-2.5', 'xl:columns-2 xl:gap-8 xl:[&>li]:break-inside-avoid xl:[&>li]:mb-2.5 xl:space-y-0' => $grouped->count() === 1 || ($key === 'new' && $grouped[$key]->count() > 4)])>
                                        @foreach ($grouped[$key] as [, $text])
                                            <li class="flex gap-3 text-sm leading-relaxed">
                                                <span @class(['mt-[7px] size-2 shrink-0 rounded-full',
                                                              'bg-emerald-500' => $key === 'new', 'bg-sky-500' => $key === 'improved', 'bg-amber-500' => $key === 'fixed'])></span>
                                                <span>{{ $text }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="card py-14 text-center text-sm text-muted">No updates match “{{ $search }}”{{ $type ? ' in '.strtolower($types[$type][0]) : '' }}.</div>
            @endforelse

            <x-pagination :paginator="$releases" label="releases" />
        </div>
    </div>
</x-layouts.app>

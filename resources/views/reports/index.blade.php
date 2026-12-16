<x-layouts.app title="Reports" breadcrumb="Reports">
    <x-page-header title="Reports" subtitle="Pick a report. Each one can be filtered by date, exported to CSV (Excel) or printed." />

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($reports as $key => [$label, $description, $icon])
            <a href="{{ route('reports.'.$key) }}" class="card group flex flex-col p-6 transition hover:-translate-y-0.5">
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-brand/10 text-brand-dark dark:text-brand"><x-icon :name="$icon" /></span>
                    <x-icon name="arrow-right" class="size-5 text-muted transition group-hover:translate-x-0.5 group-hover:text-brand-dark" />
                </div>
                <h2 class="mt-4 font-semibold">{{ $label }}</h2>
                <p class="mt-1 text-sm text-muted">{{ $description }}</p>
                <div class="mt-5 border-t border-line pt-4">
                    <p class="text-2xl font-semibold tabular-nums">{{ $headline[$key][0] }}</p>
                    <p class="text-xs text-muted">{{ $headline[$key][1] }}</p>
                </div>
            </a>
        @endforeach
    </div>
</x-layouts.app>

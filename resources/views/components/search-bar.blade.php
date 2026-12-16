@props(['placeholder' => 'Search…'])

{{-- GET filter form: search box + status filter --}}
<form method="GET" class="flex flex-wrap items-center gap-3">
    <div class="relative">
        <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
        </svg>
        <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}"
               class="w-full sm:w-64 rounded-xl border border-line bg-surface py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-brand focus:ring-4 focus:ring-brand/15">
    </div>
    <select name="status" onchange="this.form.submit()"
            class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm outline-none focus:border-brand">
        <option value="">All status</option>
        <option value="active" @selected(request('status') === 'active')>Active</option>
        <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
    </select>
    {{ $slot }}
    @if (collect(request()->only(['search', 'status', 'tier', 'balance']))->filter()->isNotEmpty())
        <a href="{{ url()->current() }}" class="text-sm text-muted hover:text-ink">Clear</a>
    @endif
</form>

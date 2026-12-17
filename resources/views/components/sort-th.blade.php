{{--
    Sortable table header. Click to sort by this column; click again to flip the direction.
    Keeps the other filters in the URL and goes back to page 1.
    <x-sort-th column="total" :sort="$sort" :dir="$dir" first="desc" align="right">Total</x-sort-th>
--}}
@props(['column', 'sort', 'dir', 'first' => 'asc', 'align' => 'left'])

@php
    $active = $sort === $column;
    $next = $active ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $next, 'page' => null]);
@endphp

<th {{ $attributes->class(['text-right' => $align === 'right']) }}
    @if ($active) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a href="{{ $url }}" title="Sort {{ $next === 'asc' ? 'ascending' : 'descending' }}"
       @class(['group/sort inline-flex items-center gap-1 whitespace-nowrap transition hover:text-ink',
               'flex-row-reverse' => $align === 'right', 'text-ink' => $active])>
        <span>{{ $slot }}</span>
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"
             @class(['size-3.5 shrink-0 transition',
                     'text-brand' => $active,
                     'opacity-0 group-hover/sort:opacity-60' => ! $active,
                     'rotate-180' => $active && $dir === 'desc'])>
            <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
        </svg>
    </a>
</th>

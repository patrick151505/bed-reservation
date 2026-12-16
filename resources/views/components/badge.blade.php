@props(['color' => 'gray'])

@php
    $colors = [
        'green' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300',
        'gray' => 'bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-300',
        'red' => 'bg-coral/10 text-coral dark:bg-coral/20',
        'purple' => 'bg-lavender/15 text-indigo dark:bg-lavender/20 dark:text-lavender',
        'cyan' => 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300', // info / in progress (not the red brand)
        'amber' => 'bg-peach/20 text-amber-600 dark:text-peach',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium', $colors[$color] ?? $colors['gray']]) }}>
    {{ $slot }}
</span>

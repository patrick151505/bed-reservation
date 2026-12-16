@props(['variant' => 'auto', 'wordmark' => true]) {{-- auto = follows dark mode, light = for white backgrounds, dark = for dark backgrounds --}}

{{-- IKF logo: the red icon, with a small wordmark next to it. Height comes from the class (default h-10). --}}
<span {{ $attributes->merge(['class' => 'inline-flex h-10 items-center gap-2.5']) }}>
    <img src="{{ asset('images/ikf.png') }}" alt="IKF" class="h-full w-auto shrink-0 object-contain">
    @if ($wordmark)
        <span class="leading-none">
            <span @class(['block text-xl font-bold tracking-tight',
                          'text-ink' => $variant === 'auto', 'text-[#2b2d42]' => $variant === 'light', 'text-white' => $variant === 'dark'])>IKF</span>
            <span @class(['mt-1 block text-[9px] font-semibold uppercase tracking-[0.2em]',
                          'text-muted' => $variant !== 'dark', 'text-white/70' => $variant === 'dark'])>Bed Reservation</span>
        </span>
    @endif
</span>

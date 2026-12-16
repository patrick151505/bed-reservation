@props(['variant' => 'auto']) {{-- auto = follows dark mode, light = for white backgrounds, dark = for dark backgrounds --}}

@if ($variant === 'auto')
    <img src="{{ asset('images/codework_sideicon.png') }}" alt="CodeWorks Solution"
         {{ $attributes->merge(['class' => 'h-10 w-auto object-contain dark:hidden']) }}>
    <img src="{{ asset('images/codework_sideicon_dark.png') }}" alt="CodeWorks Solution"
         {{ $attributes->merge(['class' => 'hidden h-10 w-auto object-contain dark:block']) }}>
@else
    <img src="{{ asset($variant === 'dark' ? 'images/codework_sideicon_dark.png' : 'images/codework_sideicon.png') }}"
         alt="CodeWorks Solution" {{ $attributes->merge(['class' => 'h-10 w-auto object-contain']) }}>
@endif

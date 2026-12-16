@props(['tier'])

@if ($tier)
    @php $hex = $tier->colorHex(); @endphp
    {{-- Tinted background + text mixed toward the ink colour, so any colour stays readable in light and dark mode --}}
    <span {{ $attributes->merge(['title' => $tier->ruleLabel()])->class('inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium') }}
          style="background: color-mix(in srgb, {{ $hex }} 16%, transparent); color: color-mix(in srgb, {{ $hex }} 70%, var(--color-ink));">
        <x-icon name="tag" class="size-3.5" /> {{ $tier->name }}
    </span>
@endif

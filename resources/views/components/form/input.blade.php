@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'prefix' => null])

<div>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-ink">
        {{ $label }} @if ($attributes->has('required'))<span class="text-coral">*</span>@endif
    </label>
    <div class="relative">
        @if ($prefix)
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-sm text-muted">{{ $prefix }}</span>
        @endif
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}"
            {{ $attributes->class(['input', 'pl-9' => $prefix, 'border-coral' => $errors->has($name)]) }}>
    </div>
    @error($name)
        <p class="mt-1.5 text-xs text-coral">{{ $message }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-xs text-muted">{{ $hint }}</p>
    @enderror
</div>

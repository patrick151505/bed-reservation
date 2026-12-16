@props(['name', 'label', 'value' => null, 'rows' => 3])

<div>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-ink">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}"
        {{ $attributes->class(['input resize-y', 'border-coral' => $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @error($name)
        <p class="mt-1.5 text-xs text-coral">{{ $message }}</p>
    @enderror
</div>

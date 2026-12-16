@props(['name', 'label', 'checked' => false, 'hint' => null])

<label class="flex cursor-pointer items-start gap-3">
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1" class="peer sr-only" @checked(old($name, $checked))>
    <span class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-gray-200 transition dark:bg-white/15 peer-checked:bg-brand
                 after:absolute after:left-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:shadow after:transition
                 peer-checked:after:translate-x-5"></span>
    <span>
        <span class="block text-sm font-medium text-ink">{{ $label }}</span>
        @if ($hint)<span class="block text-xs text-muted">{{ $hint }}</span>@endif
    </span>
</label>

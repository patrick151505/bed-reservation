{{--
    Six boxes for a 6-digit PIN. JS (data-pin-input in app.js) moves between boxes, accepts paste and
    fills the hidden input that is submitted. With autosubmit the form is sent when all 6 are typed.
--}}
@props(['name' => 'pin', 'label' => 'PIN', 'autofocus' => false, 'autosubmit' => false])

<div data-pin-input @if ($autosubmit) data-autosubmit @endif {{ $attributes }}>
    <input type="hidden" name="{{ $name }}" data-pin-value>
    <div class="flex justify-center gap-2 sm:gap-2.5" role="group" aria-label="{{ $label }}">
        @for ($i = 0; $i < 6; $i++)
            <input type="password" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="off"
                   aria-label="{{ $label }} digit {{ $i + 1 }}" data-pin-digit @if ($autofocus && $i === 0) autofocus @endif
                   class="size-12 rounded-2xl border border-[#f0dfdf] bg-white text-center text-xl font-semibold text-[#34292b] outline-none transition
                          focus:border-[#f2a6a8] focus:ring-4 focus:ring-[#fde3e3] sm:size-13">
        @endfor
    </div>
</div>

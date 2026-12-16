@props(['user', 'size' => 'size-9 text-xs'])
@if ($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" {{ $attributes->class([$size, 'shrink-0 rounded-full object-cover']) }}>
@else
    <span {{ $attributes->class([$size, 'grid shrink-0 place-items-center rounded-full bg-lavender font-semibold text-white']) }}>{{ $user->initials() }}</span>
@endif

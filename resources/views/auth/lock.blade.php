<x-layouts.auth title="Screen locked">
    @include('auth._lock-form', ['autofocus' => true])
    <script>
        // Another tab unlocked: carry on here too.
        window.addEventListener('storage', (e) => { if (e.key === 'ikf-unlocked') location.href = @js(route('dashboard')); });
    </script>
</x-layouts.auth>

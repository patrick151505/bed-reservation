@if (session('success'))
    <div data-flash class="mb-6 flex items-center justify-between gap-4 rounded-2xl border border-emerald-100 bg-emerald-50 px-5 py-3 text-sm text-emerald-700
                           dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300">
        <span>{{ session('success') }}</span>
        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 dark:hover:text-emerald-200" aria-label="Dismiss">&times;</button>
    </div>
@endif

@if (session('error'))
    <div class="mb-6 rounded-2xl border border-coral/20 bg-coral/10 px-5 py-3 text-sm text-coral">{{ session('error') }}</div>
@endif

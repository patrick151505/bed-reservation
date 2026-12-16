<x-layouts.app title="Settings" breadcrumb="Settings">
    <x-page-header title="Settings" subtitle="System-wide settings for all admins" />

    <form method="POST" action="{{ route('settings.update') }}" class="card max-w-4xl">
        @csrf
        @method('PUT')

        <div class="mb-6">
            <h2 class="font-semibold">Notifications</h2>
            <p class="mt-1 text-xs text-muted">Shown in the bell at the top and on the Notifications page. Each reminder day shows as a new unread notification.</p>
        </div>

        @if ($errors->any())
            <ul class="mb-5 list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        @endif

        <div class="divide-y divide-line">
            @foreach (\App\Services\Notifications::TYPES as $key => [$label, $hint, , $defaultDays, $daysLabel, $single])
                @php $current = $notifications[$key]; @endphp
                <div class="grid gap-4 py-5 md:grid-cols-[1fr_16rem] md:items-center">
                    <x-form.toggle :name="'notifications['.$key.'][enabled]'" :label="$label" :checked="old('notifications.'.$key.'.enabled', $current['enabled'])" :hint="$hint" />
                    @if ($defaultDays !== null)
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-muted">{{ $daysLabel }}</label>
                            <input name="notifications[{{ $key }}][days]" @if ($single) type="number" min="1" max="60" @endif
                                   value="{{ old('notifications.'.$key.'.days', implode(', ', $current['days'] ?? [])) }}"
                                   placeholder="{{ implode(', ', $defaultDays) }}"
                                   @class(['input py-2.5', 'border-coral' => $errors->has('notifications.'.$key.'.days')])>
                            @unless ($single)<p class="mt-1 text-[11px] text-muted">Separate with commas, e.g. <b>3, 0</b> = 3 days before and on the day.</p>@endunless
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-6 flex gap-3">
            <button type="submit" class="btn-primary">Save Settings</button>
        </div>
    </form>
</x-layouts.app>

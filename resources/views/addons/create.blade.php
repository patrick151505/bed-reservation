<x-layouts.app title="New Add-on" breadcrumb="Add-ons">
    <x-page-header title="New Add-on" />

    <form method="POST" action="{{ route('addons.store') }}" class="card max-w-3xl">
        @include('addons._form')
        <div class="mt-8 flex gap-3">
            <button type="submit" class="btn-primary">Save Add-on</button>
            <a href="{{ route('addons.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

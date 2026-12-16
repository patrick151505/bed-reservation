<x-layouts.app title="New Client" breadcrumb="Clients">
    <x-page-header title="New Client" subtitle="Special pricing can be set after saving." />

    <form method="POST" action="{{ route('clients.store') }}" class="card max-w-3xl">
        @include('clients._form')

        <div class="mt-8 flex gap-3">
            <button type="submit" class="btn-primary">Save Client</button>
            <a href="{{ route('clients.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

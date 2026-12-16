<x-layouts.app :title="'Edit '.$client->name" breadcrumb="Clients">
    <x-page-header :title="'Edit '.$client->name" />

    <form method="POST" action="{{ route('clients.update', $client) }}" class="card max-w-3xl">
        @method('PUT')
        @include('clients._form')

        <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('clients.show', $client) }}" class="btn-secondary">Cancel</a>
            </div>
            <button type="submit" form="delete-client" class="btn-danger">Delete</button>
        </div>
    </form>

    <form id="delete-client" method="POST" action="{{ route('clients.destroy', $client) }}"
          onsubmit="return confirm(@js('Delete '.$client->name.'?'))">
        @csrf @method('DELETE')
    </form>
</x-layouts.app>

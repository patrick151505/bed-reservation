<x-layouts.app :title="'Edit '.$warehouse->name" breadcrumb="Warehouses">
    <x-page-header :title="'Edit '.$warehouse->name" />

    <form method="POST" action="{{ route('warehouses.update', $warehouse) }}" class="card max-w-3xl">
        @method('PUT')
        @include('warehouses._form')
        <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('warehouses.index') }}" class="btn-secondary">Cancel</a>
            </div>
            @unless ($warehouse->is_default)
                <button type="submit" form="delete-warehouse" class="btn-danger">Delete</button>
            @endunless
        </div>
    </form>

    <form id="delete-warehouse" method="POST" action="{{ route('warehouses.destroy', $warehouse) }}"
          onsubmit="return confirm(@js('Delete '.$warehouse->name.'?'))">
        @csrf @method('DELETE')
    </form>
</x-layouts.app>

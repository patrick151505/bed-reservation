<x-layouts.app :title="'Edit '.$addon->name" breadcrumb="Add-ons">
    <x-page-header :title="'Edit '.$addon->name" subtitle="Existing quotations keep the price they were made with." />

    <form method="POST" action="{{ route('addons.update', $addon) }}" class="card max-w-3xl">
        @method('PUT')
        @include('addons._form')
        <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('addons.index') }}" class="btn-secondary">Cancel</a>
            </div>
            <button type="submit" form="delete-addon" class="btn-danger">Delete</button>
        </div>
    </form>

    <form id="delete-addon" method="POST" action="{{ route('addons.destroy', $addon) }}"
          onsubmit="return confirm(@js('Delete '.$addon->name.'?'))">
        @csrf @method('DELETE')
    </form>
</x-layouts.app>

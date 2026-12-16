<x-layouts.app title="Edit {{ $product->name }}" breadcrumb="Products">
    <x-page-header :title="'Edit '.$product->name" subtitle="Stock counts are changed from the product page (Stock Adjustment)." />

    <form method="POST" action="{{ route('products.update', $product) }}" class="card max-w-3xl">
        @method('PUT')
        @include('products._form')

        <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('products.show', $product) }}" class="btn-secondary">Cancel</a>
            </div>
            <button type="submit" form="delete-product" class="btn-danger">Delete</button>
        </div>
    </form>

    <form id="delete-product" method="POST" action="{{ route('products.destroy', $product) }}"
          onsubmit="return confirm(@js('Delete '.$product->name.'?'))">
        @csrf @method('DELETE')
    </form>
</x-layouts.app>

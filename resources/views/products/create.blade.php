<x-layouts.app title="New Product" breadcrumb="Products">
    <x-page-header title="New Product" subtitle="Add a bed type to your inventory" />

    <form method="POST" action="{{ route('products.store') }}" class="card max-w-3xl">
        @include('products._form')

        <div class="mt-8 flex gap-3">
            <button type="submit" class="btn-primary">Save Product</button>
            <a href="{{ route('products.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

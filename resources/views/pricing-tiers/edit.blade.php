<x-layouts.app :title="'Edit '.$tier->name" breadcrumb="Pricing Tiers">
    <x-page-header :title="'Edit '.$tier->name" subtitle="Changes apply to new quotations. Existing quotations keep their prices." />

    <form method="POST" action="{{ route('pricing-tiers.update', $tier) }}">
        @method('PUT')
        @include('pricing-tiers._form')

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save Changes</button>
                <a href="{{ route('pricing-tiers.show', $tier) }}" class="btn-secondary">Cancel</a>
            </div>
            <button type="submit" form="delete-tier" class="btn-danger">Delete</button>
        </div>
    </form>

    <form id="delete-tier" method="POST" action="{{ route('pricing-tiers.destroy', $tier) }}"
          onsubmit="return confirm(@js('Delete tier '.$tier->name.'? Tagged clients will go back to base prices.'))">
        @csrf @method('DELETE')
    </form>
</x-layouts.app>

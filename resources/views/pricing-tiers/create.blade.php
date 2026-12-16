<x-layouts.app title="New Pricing Tier" breadcrumb="Pricing Tiers">
    <x-page-header title="New Pricing Tier" subtitle="One rule applied to every product for the clients you tag." />

    <form method="POST" action="{{ route('pricing-tiers.store') }}">
        @include('pricing-tiers._form')

        <div class="mt-6 flex gap-3">
            <button type="submit" class="btn-primary">Save Tier</button>
            <a href="{{ route('pricing-tiers.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

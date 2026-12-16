<x-layouts.app :title="'Edit '.$quotation->quote_no" breadcrumb="Quotations">
    <x-page-header :title="'Edit '.$quotation->quote_no" subtitle="Prices are re-checked against the client's current pricing when you save." />

    @if ($quotation->parent?->status === 'accepted')
        <p class="mb-6 rounded-2xl bg-lavender/10 px-5 py-3 text-sm">
            Revising <a href="{{ route('quotations.show', $quotation->parent) }}" class="font-medium text-brand-dark hover:underline">{{ $quotation->parent->quote_no }}</a>.
            Its beds are counted as yours in the availability check. When you accept this revision, it replaces the original booking.
        </p>
    @endif

    <form method="POST" action="{{ route('quotations.update', $quotation) }}">
        @method('PUT')
        @include('quotations._form')
    </form>
</x-layouts.app>

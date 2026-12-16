<x-layouts.app title="New Quotation" breadcrumb="Quotations">
    <x-page-header title="New Quotation" subtitle="Saved as a draft. Beds are only booked once the quotation is accepted." />

    <form method="POST" action="{{ route('quotations.store') }}">
        @include('quotations._form')
    </form>
</x-layouts.app>

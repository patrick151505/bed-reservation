<x-layouts.app title="Products" breadcrumb="Products">
    <x-page-header title="Products" subtitle="Bed types, daily rates and stock counts">
        <x-slot:actions>
            <a href="{{ route('products.create') }}" class="btn-primary">+ New Product</a>
        </x-slot:actions>
    </x-page-header>

    {{-- Stock summary --}}
    <section class="mb-6 grid grid-cols-3 gap-2.5 sm:gap-5">
        @foreach ([
            ['Bed types', $totals->types, 'bg-lavender', 'bed'],
            ['Total beds owned', $totals->total, 'bg-indigo', 'clipboard'],
            ['In maintenance', $totals->maintenance, 'bg-peach', 'warning'],
        ] as [$label, $value, $bg, $icon])
            <div class="{{ $bg }} flex min-w-0 items-center gap-4 rounded-2xl p-3.5 text-white shadow-[var(--shadow-soft)] sm:p-5">
                <div class="hidden size-12 shrink-0 place-items-center rounded-xl bg-white/20 sm:grid"><x-icon :name="$icon" class="size-6" /></div>
                <div class="min-w-0">
                    <p class="text-lg font-semibold leading-tight [overflow-wrap:anywhere] sm:text-2xl">{{ number_format($value) }}</p>
                    <p class="text-[10px] font-medium uppercase tracking-wide opacity-90 sm:text-xs">{{ $label }}</p>
                </div>
            </div>
        @endforeach
    </section>

    <div class="card">
        <div class="mb-5">
            <x-search-bar placeholder="Search name or SKU…" />
        </div>

        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Product</th>
                        <th class="text-right">Daily rate</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Maintenance</th>
                        <th class="text-right">Rentable</th>
                        <th class="text-center">Buffer</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td class="font-mono text-xs text-muted">{{ $product->sku }}</td>
                            <td>
                                <a href="{{ route('products.show', $product) }}" class="font-medium hover:text-brand-dark">{{ $product->name }}</a>
                            </td>
                            <td class="text-right">{{ money($product->base_price) }}</td>
                            <td class="text-right">{{ number_format($product->total_quantity) }}</td>
                            <td class="text-right">{{ number_format($product->maintenance_quantity) }}</td>
                            <td class="text-right font-semibold">{{ number_format($product->rentableQuantity()) }}</td>
                            <td class="text-center text-muted">{{ $product->buffer_days }}d</td>
                            <td>
                                <x-badge :color="$product->is_active ? 'green' : 'gray'">{{ $product->is_active ? 'Active' : 'Inactive' }}</x-badge>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('products.edit', $product) }}" class="text-sm text-muted hover:text-brand-dark">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-muted">
                                No products found. <a href="{{ route('products.create') }}" class="font-medium text-brand-dark">Add your first bed type</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination :paginator="$products" label="products" />
    </div>
</x-layouts.app>

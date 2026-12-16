<x-layouts.app :title="$tier->name" breadcrumb="Pricing Tiers">
    <x-page-header :title="$tier->name" :subtitle="$tier->description">
        <x-slot:actions>
            <x-tier-badge :tier="$tier" />
            @unless ($tier->is_active)<x-badge>Inactive</x-badge>@endunless
            <a href="{{ route('pricing-tiers.edit', $tier) }}" class="btn-secondary">Edit</a>
            <a href="{{ route('pricing-tiers.index') }}" class="btn-secondary">Back</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-5">
        <div class="card xl:col-span-3">
            <div class="mb-4 flex items-baseline justify-between gap-3">
                <h2 class="font-semibold">Prices with this tier</h2>
                <span class="text-sm font-semibold {{ $tier->direction === 'markup' ? 'text-coral' : 'text-brand-dark' }}">{{ $tier->ruleLabel() }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Product</th><th class="text-right">Base / day</th><th class="text-right">Tier / day</th><th class="text-right">Difference</th></tr></thead>
                    <tbody>
                        @forelse ($products as $product)
                            @php $price = $tier->apply($product->base_price); $diff = $price - (float) $product->base_price; @endphp
                            <tr>
                                <td><span class="font-medium">{{ $product->name }}</span> <span class="font-mono text-xs text-muted">{{ $product->sku }}</span></td>
                                <td class="text-right text-muted">{{ money($product->base_price) }}</td>
                                <td class="text-right font-semibold">{{ money($price) }}</td>
                                <td class="text-right {{ $diff < 0 ? 'text-brand-dark' : ($diff > 0 ? 'text-coral' : 'text-muted') }}">
                                    {{ $diff > 0 ? '+' : ($diff < 0 ? '−' : '') }}{{ money(abs($diff)) }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-muted">No active products yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card xl:col-span-2">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold">Tagged clients <span class="ml-1 text-sm font-normal text-muted">({{ number_format($clients->total()) }})</span></h2>
                <a href="{{ route('clients.index', ['tier' => $tier->id]) }}" class="text-sm font-medium text-brand-dark hover:underline">Open in list</a>
            </div>
            @forelse ($clients as $client)
                <a href="{{ route('clients.show', $client) }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition hover:bg-panel">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-lavender/15 text-xs font-semibold text-indigo">
                        {{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}
                    </span>
                    <span class="text-sm font-medium">{{ $client->name }}</span>
                </a>
            @empty
                <p class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">
                    No clients yet. Pick this tier on a client's edit page.
                </p>
            @endforelse
            <x-pagination :paginator="$clients" label="clients" />
        </div>
    </div>
</x-layouts.app>

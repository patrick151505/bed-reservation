<x-layouts.app title="Pricing Tiers" breadcrumb="Pricing Tiers">
    <x-page-header title="Pricing Tiers" subtitle="Reusable price rules you tag onto clients (e.g. Silver = ₱10 off per day)">
        <x-slot:actions>
            <a href="{{ route('pricing-tiers.create') }}" class="btn-primary">+ New Tier</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card mb-6 flex flex-wrap items-center gap-x-8 gap-y-2 text-sm text-muted">
        <span class="font-medium text-ink">Price order:</span>
        <span><span class="font-semibold text-ink">1.</span> Client special price (per product)</span>
        <span><span class="font-semibold text-ink">2.</span> Client's pricing tier</span>
        <span><span class="font-semibold text-ink">3.</span> Product base price</span>
    </div>

    @if ($tiers->isEmpty())
        <div class="card py-14 text-center">
            <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-lavender/15 text-indigo"><x-icon name="tag" class="size-7" /></div>
            <p class="mt-4 font-medium">No pricing tiers yet</p>
            <p class="mt-1 text-sm text-muted">Create tiers like Silver, Gold or Platinum, then tag your clients.</p>
            <a href="{{ route('pricing-tiers.create') }}" class="btn-primary mt-5">+ Create first tier</a>
        </div>
    @else
        <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($tiers as $tier)
                <a href="{{ route('pricing-tiers.show', $tier) }}" class="card group transition hover:-translate-y-0.5">
                    <div class="flex items-start justify-between gap-3">
                        <x-tier-badge :tier="$tier" class="text-sm" />
                        @unless ($tier->is_active)<x-badge>Inactive</x-badge>@endunless
                    </div>
                    <p class="mt-4 text-2xl font-semibold {{ $tier->direction === 'markup' ? 'text-coral' : 'text-ink' }}">
                        {{ $tier->ruleLabel() }}
                    </p>
                    <p class="text-xs text-muted">per bed, per day · all products</p>
                    @if ($tier->description)
                        <p class="mt-3 line-clamp-2 text-sm text-muted">{{ $tier->description }}</p>
                    @endif
                    <div class="mt-5 flex items-center justify-between border-t border-line pt-4 text-sm">
                        <span class="text-muted"><span class="font-semibold text-ink">{{ $tier->clients_count }}</span> client(s)</span>
                        <span class="font-medium text-brand-dark opacity-0 transition group-hover:opacity-100">View →</span>
                    </div>
                </a>
            @endforeach
        </div>
        <x-pagination :paginator="$tiers" label="tiers" />
    @endif
</x-layouts.app>

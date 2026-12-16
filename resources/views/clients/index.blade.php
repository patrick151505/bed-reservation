<x-layouts.app title="Clients" breadcrumb="Clients">
    <x-page-header title="Clients" subtitle="Hotels and other clients who rent beds">
        <x-slot:actions>
            <a href="{{ route('clients.create') }}" class="btn-primary">+ New Client</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        <div class="mb-5">
            <x-search-bar placeholder="Search name, contact, address…">
                <select name="tier" onchange="this.form.submit()"
                        class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm outline-none focus:border-brand">
                    <option value="">All tiers</option>
                    @foreach ($tiers as $tier)
                        <option value="{{ $tier->id }}" @selected((int) request('tier') === $tier->id)>{{ $tier->name }}</option>
                    @endforeach
                </select>
                <select name="balance" onchange="this.form.submit()"
                        class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm outline-none focus:border-brand">
                    <option value="">Any balance</option>
                    <option value="owing" @selected(request('balance') === 'owing')>With balance</option>
                    <option value="overdue" @selected(request('balance') === 'overdue')>Overdue</option>
                </select>
            </x-search-bar>
        </div>

        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Contact</th>
                        <th>Terms</th>
                        <th class="text-right">Balance</th>
                        <th>Default location</th>
                        <th class="text-center">Special prices</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clients as $client)
                        <tr>
                            <td>
                                <a href="{{ route('clients.show', $client) }}" class="flex items-center gap-3 font-medium hover:text-brand-dark">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-lavender/15 text-xs font-semibold text-indigo">
                                        {{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}
                                    </span>
                                    {{ $client->name }}
                                </a>
                                @if ($client->pricingTier)
                                    <x-tier-badge :tier="$client->pricingTier" class="ml-11 mt-1" />
                                @endif
                            </td>
                            <td>
                                <p>{{ $client->contact_person ?: '—' }}</p>
                                @if ($client->phone)<p class="whitespace-nowrap text-xs text-muted">{{ $client->phone }}</p>@endif
                            </td>
                            <td class="whitespace-nowrap">{{ $client->termLabel() }}</td>
                            <td class="whitespace-nowrap text-right">
                                @if ((float) $client->balance > 0)
                                    <p class="font-semibold">{{ money($client->balance) }}</p>
                                    @if ((float) $client->overdue > 0)
                                        <p class="text-xs font-medium text-coral">{{ money($client->overdue) }} overdue</p>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="max-w-64 text-muted">
                                @if ($client->defaultAddress)
                                    <p class="truncate" title="{{ $client->defaultAddress->address }}">
                                        <span class="font-medium text-ink">{{ $client->defaultAddress->label }}</span> · {{ $client->defaultAddress->address }}
                                    </p>
                                    @if ($client->addresses_count > 1)
                                        <p class="text-xs">+{{ $client->addresses_count - 1 }} more</p>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-center">
                                @if ($client->product_prices_count)
                                    <x-badge color="purple">{{ $client->product_prices_count }}</x-badge>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <x-badge :color="$client->is_active ? 'green' : 'gray'">{{ $client->is_active ? 'Active' : 'Inactive' }}</x-badge>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('clients.edit', $client) }}" class="text-sm text-muted hover:text-brand-dark">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-muted">
                                No clients found. <a href="{{ route('clients.create') }}" class="font-medium text-brand-dark">Add your first client</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination :paginator="$clients" label="clients" />
    </div>
</x-layouts.app>

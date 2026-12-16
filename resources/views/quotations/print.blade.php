<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="robots" content="noindex, nofollow, noarchive">
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <meta charset="utf-8">
    <title>{{ $quotation->quote_no }} · {{ $quotation->client->name }}</title>
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 14mm; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
    </style>
</head>
<body class="bg-canvas font-sans text-[13px] text-ink antialiased">
    @php $company = config('app.company'); @endphp

    <div class="no-print mx-auto flex max-w-[820px] justify-end gap-3 px-4 pt-6">
        <button onclick="window.print()" class="btn-primary py-2.5">Print / Save as PDF</button>
        <button onclick="window.close()" class="btn-secondary py-2.5">Close</button>
    </div>

    <div class="sheet mx-auto my-6 max-w-[820px] bg-white p-10 text-[#2b2d42] shadow-[var(--shadow-soft)]">
        {{-- Header --}}
        <div class="flex items-start justify-between gap-6 border-b border-[#eceef5] pb-6">
            <div>
                <x-logo variant="light" class="h-10" />
                <div class="mt-3 text-xs leading-relaxed text-[#6b6e8a]">
                    <p class="font-semibold text-[#2b2d42]">{{ $company['name'] }}</p>
                    @if ($company['address'])<p>{{ $company['address'] }}</p>@endif
                    <p>{{ collect([$company['phone'], $company['email']])->filter()->implode(' · ') }}</p>
                </div>
            </div>
            <div class="text-right">
                <p class="text-2xl font-semibold tracking-tight">QUOTATION</p>
                <p class="mt-1 font-mono text-sm">{{ $quotation->quote_no }}</p>
                <p class="mt-2 text-xs text-[#6b6e8a]">Date: {{ $quotation->created_at->format('M d, Y') }}</p>
                @if ($quotation->valid_until)<p class="text-xs text-[#6b6e8a]">Valid until: {{ $quotation->valid_until->format('M d, Y') }}</p>@endif
                @if ($quotation->po_number)<p class="text-xs text-[#6b6e8a]">P.O. No: <span class="font-mono text-[#1c1d36]">{{ $quotation->po_number }}</span></p>@endif
                @if ($quotation->so_number)<p class="text-xs text-[#6b6e8a]">S.O. No: <span class="font-mono text-[#1c1d36]">{{ $quotation->so_number }}</span></p>@endif
            </div>
        </div>

        {{-- Client & rental --}}
        <div class="grid grid-cols-2 gap-8 py-6">
            <div>
                <p class="text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Quotation for</p>
                <p class="mt-1 font-semibold">{{ $quotation->client->name }}</p>
                @if ($quotation->client->contact_person)<p>{{ $quotation->client->contact_person }}</p>@endif
                <p class="text-[#6b6e8a]">{{ collect([$quotation->client->phone, $quotation->client->email])->filter()->implode(' · ') }}</p>
                @if ($quotation->delivery_address)
                    <p class="mt-2 text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Deliver to</p>
                    <p class="whitespace-pre-line">{{ $quotation->delivery_address }}</p>
                @endif
            </div>
            <div>
                <p class="text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Rental period</p>
                <p class="mt-1 font-semibold">{{ $quotation->start_date->format('M d, Y') }} – {{ $quotation->end_date->format('M d, Y') }}</p>
                <p class="text-[#6b6e8a]">{{ $quotation->days }} {{ Str::plural('day', $quotation->days) }}</p>
            </div>
        </div>

        {{-- Lines --}}
        <table class="w-full text-left">
            <thead>
                <tr class="border-y border-[#eceef5] text-[11px] uppercase tracking-wider text-[#9a9cb8]">
                    <th class="py-2.5 font-medium">Description</th>
                    <th class="py-2.5 text-right font-medium">Qty</th>
                    <th class="py-2.5 text-right font-medium">Rate</th>
                    <th class="py-2.5 text-right font-medium">Days</th>
                    <th class="py-2.5 text-right font-medium">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quotation->items as $item)
                    <tr class="border-b border-[#f3f4f8]">
                        <td class="py-2.5">{{ $item->product_name }}</td>
                        <td class="py-2.5 text-right">{{ number_format($item->quantity) }}</td>
                        <td class="py-2.5 text-right">{{ money($item->unit_price) }}<span class="text-[#9a9cb8]">/day</span></td>
                        <td class="py-2.5 text-right">{{ $quotation->days }}</td>
                        <td class="py-2.5 text-right">{{ money($item->line_total) }}</td>
                    </tr>
                @endforeach
                @foreach ($quotation->addons as $addon)
                    <tr class="border-b border-[#f3f4f8]">
                        <td class="py-2.5">{{ $addon->name }}</td>
                        <td class="py-2.5 text-right">{{ number_format($addon->quantity) }}</td>
                        <td class="py-2.5 text-right">{{ money($addon->unit_price) }}@if ($addon->charge_type === 'per_day')<span class="text-[#9a9cb8]">/day</span>@endif</td>
                        <td class="py-2.5 text-right">{{ $addon->charge_type === 'per_day' ? $quotation->days : '—' }}</td>
                        <td class="py-2.5 text-right">{{ money($addon->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Totals --}}
        <div class="mt-6 flex justify-end">
            <dl class="w-72 space-y-1.5">
                <div class="flex justify-between"><dt class="text-[#6b6e8a]">Subtotal</dt><dd>{{ money($quotation->items_total + $quotation->addons_total) }}</dd></div>
                @if ((float) $quotation->discount)
                    <div class="flex justify-between"><dt class="text-[#6b6e8a]">Discount</dt><dd>− {{ money($quotation->discount) }}</dd></div>
                @endif
                @if ((float) $quotation->tax_rate)
                    <div class="flex justify-between"><dt class="text-[#6b6e8a]">VAT {{ rtrim(rtrim($quotation->tax_rate, '0'), '.') }}%</dt><dd>{{ money($quotation->tax_amount) }}</dd></div>
                @endif
                <div class="flex justify-between border-t border-[#2b2d42] pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ money($quotation->total) }}</dd></div>
            </dl>
        </div>

        @if ($quotation->payment_terms || $quotation->terms || $quotation->notes)
            <div class="mt-8 space-y-4 border-t border-[#eceef5] pt-4">
                @if ($quotation->payment_terms)
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Payment terms</p>
                        <p class="mt-1 font-medium">{{ $quotation->payment_terms }}</p>
                    </div>
                @endif
                @if ($quotation->terms)
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Terms &amp; conditions</p>
                        <p class="mt-1 whitespace-pre-line text-[#6b6e8a]">{{ $quotation->terms }}</p>
                    </div>
                @endif
                @if ($quotation->notes)
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-[#9a9cb8]">Notes</p>
                        <p class="mt-1 whitespace-pre-line text-[#6b6e8a]">{{ $quotation->notes }}</p>
                    </div>
                @endif
            </div>
        @endif

        <div class="mt-14 grid grid-cols-2 gap-10 text-xs text-[#6b6e8a]">
            <div class="border-t border-[#c9cbe0] pt-2">Prepared by</div>
            <div class="border-t border-[#c9cbe0] pt-2">Conforme (client signature &amp; date)</div>
        </div>
    </div>
</body>
</html>

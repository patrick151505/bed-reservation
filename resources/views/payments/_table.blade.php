{{-- Payments list. $payments; $showBooking / $showClient add those columns. --}}
@php
    $showBooking ??= false;
    $showClient ??= false;
    $readOnly ??= false; // reports: no Remove button
@endphp
<div class="overflow-x-auto">
    <table class="table">
        <thead>
            <tr>
                <th>Date</th>
                @if ($showClient)<th>Client</th>@endif
                @if ($showBooking)<th>Booking</th>@endif
                <th class="text-right">Amount</th>
                <th>Method</th>
                <th>Reference</th>
                <th>Proof</th>
                <th>Recorded by</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td class="whitespace-nowrap">{{ $payment->paid_at->format('M d, Y') }}</td>
                    @if ($showClient)
                        <td><a href="{{ route('clients.show', $payment->client_id) }}" class="font-medium hover:text-brand-dark">{{ $payment->client?->name }}</a></td>
                    @endif
                    @if ($showBooking)
                        <td><a href="{{ route('quotations.show', $payment->quotation_id) }}" class="font-mono text-sm hover:text-brand-dark">{{ $payment->quotation?->quote_no }}</a></td>
                    @endif
                    <td class="whitespace-nowrap text-right font-semibold">{{ money($payment->amount) }}</td>
                    <td class="whitespace-nowrap">{{ $payment->methodLabel() }}</td>
                    <td class="max-w-48">
                        <p class="truncate">{{ $payment->reference ?: '—' }}</p>
                        @if ($payment->notes)<p class="truncate text-xs text-muted" title="{{ $payment->notes }}">{{ $payment->notes }}</p>@endif
                    </td>
                    <td>
                        @if ($payment->proof_path)
                            <a href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 text-xs font-medium text-brand-dark hover:underline">
                                <x-icon name="eye" class="size-4" /> View
                            </a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-muted">{{ $payment->recorder?->name ?? '—' }}</td>
                    <td class="text-right">
                        @unless ($readOnly)
                        <form method="POST" action="{{ route('payments.destroy', $payment) }}"
                              onsubmit="return confirm(@js('Remove the payment of '.money($payment->amount).' on '.$payment->paid_at->format('M d, Y').'? The balance goes back up.'))">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-muted hover:text-coral">Remove</button>
                        </form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-8 text-center text-muted">No payments recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

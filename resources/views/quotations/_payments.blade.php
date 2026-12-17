{{-- Payments for an accepted booking: due date, paid, balance, history. --}}
@php $pay = $quotation->paymentStatus(); @endphp
<div class="card">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="flex items-center gap-2 font-semibold">
                Payments
                @if ($pay)<x-badge :color="$pay[2]">{{ $pay[1] }}</x-badge>@endif
            </h2>
            <p class="mt-0.5 text-xs text-muted">
                Credit term {{ $quotation->term_days !== null ? $quotation->term_days.' days' : '—' }} from the start date
                @if ($quotation->payment_terms) · {{ $quotation->payment_terms }} @endif
            </p>
        </div>
        @if ($quotation->status === 'accepted' && $quotation->balance() > 0)
            <button type="button" data-toggle="#payment-panel" class="btn-primary py-2.5">+ Record Payment</button>
        @endif
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
        <div class="min-w-0 rounded-2xl bg-panel px-3.5 py-3 sm:px-5 sm:py-4">
            <p class="text-xs uppercase tracking-wide text-muted">Balance</p>
            <p @class(['mt-1 text-lg font-semibold [overflow-wrap:anywhere] sm:text-2xl', 'text-coral' => $quotation->isOverdue(), 'text-emerald-600 dark:text-emerald-300' => $quotation->balance() <= 0])>
                {{ money($quotation->balance()) }}
            </p>
            <p class="mt-0.5 text-xs text-muted">of {{ money($quotation->total) }}</p>
        </div>
        <div class="min-w-0 rounded-2xl bg-panel px-3.5 py-3 sm:px-5 sm:py-4">
            <p class="text-xs uppercase tracking-wide text-muted">Paid</p>
            <p class="mt-1 text-lg font-semibold [overflow-wrap:anywhere] sm:text-2xl">{{ money($quotation->amount_paid) }}</p>
            <p class="mt-0.5 text-xs text-muted">{{ $quotation->payments->count() }} {{ \Illuminate\Support\Str::plural('payment', $quotation->payments->count()) }}</p>
        </div>
        <div class="col-span-2 min-w-0 rounded-2xl bg-panel px-3.5 py-3 sm:col-span-1 sm:px-5 sm:py-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs uppercase tracking-wide text-muted">Due date</p>
                @if ($quotation->status === 'accepted')
                    <button type="button" data-toggle="#due-date-form" class="text-xs font-medium text-brand-dark hover:underline">Change</button>
                @endif
            </div>
            <p @class(['mt-1 text-lg font-semibold sm:text-2xl', 'text-coral' => $quotation->isOverdue()])>{{ $quotation->due_date?->format('M d, Y') ?? '—' }}</p>
            <p @class(['mt-0.5 text-xs', 'font-medium text-coral' => $quotation->isOverdue(), 'text-muted' => ! $quotation->isOverdue()])>
                @if ($quotation->balance() <= 0)
                    Fully paid
                @elseif (! $quotation->due_date)
                    No due date
                @elseif ($quotation->isOverdue())
                    {{ (int) $quotation->due_date->diffInDays(today()) }} days overdue
                @elseif ($quotation->due_date->isToday())
                    Due today
                @else
                    Due in {{ (int) today()->diffInDays($quotation->due_date) }} days
                @endif
            </p>
            @if ($quotation->status === 'accepted')
                <form id="due-date-form" method="POST" action="{{ route('quotations.due-date', $quotation) }}" @class(['mt-3 flex gap-2', 'hidden' => ! $errors->has('due_date')])>
                    @csrf @method('PUT')
                    <input type="date" name="due_date" required value="{{ old('due_date', $quotation->due_date?->toDateString()) }}" class="input py-2 text-sm">
                    <button type="submit" class="btn-primary px-4 py-2">Save</button>
                </form>
                @error('due_date')<p class="mt-1 text-xs text-coral">{{ $message }}</p>@enderror
            @endif
        </div>
    </div>

    @if ($quotation->status === 'accepted' && $quotation->balance() > 0)
        <div class="mt-5">
            @include('payments._form', ['bookings' => collect([$quotation])])
        </div>
    @endif

    <div class="mt-5">
        @include('payments._table', ['payments' => $quotation->payments])
    </div>
</div>

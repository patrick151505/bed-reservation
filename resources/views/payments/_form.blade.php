{{--
    Record a payment. Toggled with data-toggle="#payment-panel".
    $bookings: accepted bookings that still owe money (one = fixed, several = pick one).
--}}
@php
    $paymentErrors = $errors->getBag('payment');
    $openPayment = $paymentErrors->isNotEmpty() || session('open_payment');
    $selectedId = (int) old('quotation_id', $bookings->first()?->id);
    $selected = $bookings->firstWhere('id', $selectedId) ?? $bookings->first();
@endphp

<form id="payment-panel" method="POST" action="{{ route('payments.store') }}" enctype="multipart/form-data" data-payment-form
      @class(['rounded-2xl border border-indigo/25 bg-lavender/10 p-5', 'hidden' => ! $openPayment])>
    @csrf

    <div class="mb-4 flex items-start justify-between gap-3">
        <div>
            <p class="font-semibold">Record Payment</p>
            <p class="text-xs text-muted">Money received from the client for a booking. Proof (receipt, deposit slip) is optional: PDF or image, up to 10 MB.</p>
        </div>
        <button type="button" data-toggle="#payment-panel" class="text-xl leading-none text-muted hover:text-ink" aria-label="Close">&times;</button>
    </div>

    @if ($paymentErrors->isNotEmpty())
        <ul class="mb-4 list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
            @foreach (collect($paymentErrors->all())->unique() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @if ($bookings->count() === 1)
            <input type="hidden" name="quotation_id" value="{{ $selected->id }}">
            <div class="rounded-xl bg-surface px-4 py-3 md:col-span-2 xl:col-span-4">
                <p class="text-xs text-muted">Booking</p>
                <p class="font-medium"><span class="font-mono">{{ $selected->quote_no }}</span> · balance <b>{{ money($selected->balance()) }}</b>
                    @if ($selected->due_date) · due {{ $selected->due_date->format('M d, Y') }} @endif</p>
            </div>
        @else
            <div class="md:col-span-2 xl:col-span-4">
                <label class="mb-1.5 block text-sm font-medium">Booking <span class="text-coral">*</span></label>
                <select name="quotation_id" required data-payment-booking class="input">
                    @foreach ($bookings as $b)
                        <option value="{{ $b->id }}" data-balance="{{ $b->balance() }}" @selected($b->id === $selected->id)>
                            {{ $b->quote_no }} · balance {{ money($b->balance()) }}{{ $b->due_date ? ' · due '.$b->due_date->format('M d, Y') : '' }}{{ $b->isOverdue() ? ' · OVERDUE' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        <div>
            <label for="pay-amount" class="mb-1.5 block text-sm font-medium">Amount <span class="text-coral">*</span></label>
            <div class="relative">
                <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-sm text-muted">{{ config('app.currency_symbol') }}</span>
                <input id="pay-amount" type="number" name="amount" step="0.01" min="0.01" max="{{ $selected->balance() }}" required
                       value="{{ old('amount') }}" data-payment-amount
                       @class(['input pl-9', 'border-coral' => $paymentErrors->has('amount')])>
            </div>
            <button type="button" data-payment-full class="mt-1.5 text-xs font-medium text-brand-dark hover:underline">
                Full balance ({{ money($selected->balance()) }})
            </button>
        </div>
        <div>
            <label for="pay-date" class="mb-1.5 block text-sm font-medium">Date received <span class="text-coral">*</span></label>
            <input id="pay-date" type="date" name="paid_at" required max="{{ today()->toDateString() }}"
                   value="{{ old('paid_at', today()->toDateString()) }}" @class(['input', 'border-coral' => $paymentErrors->has('paid_at')])>
        </div>
        <div>
            <label for="pay-method" class="mb-1.5 block text-sm font-medium">Method <span class="text-coral">*</span></label>
            <select id="pay-method" name="method" required class="input">
                @foreach (\App\Models\Payment::METHODS as $key => $label)
                    <option value="{{ $key }}" @selected(old('method', 'bank_transfer') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="pay-ref" class="mb-1.5 block text-sm font-medium">Reference no.</label>
            <input id="pay-ref" name="reference" maxlength="100" value="{{ old('reference') }}" placeholder="OR / check / transfer no." class="input">
        </div>
        <div class="md:col-span-2">
            <label for="pay-notes" class="mb-1.5 block text-sm font-medium">Notes</label>
            <input id="pay-notes" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="Optional" class="input">
        </div>
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-medium">Proof of payment</label>
            <label @class(['flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed px-4 py-3 text-sm transition hover:border-brand hover:bg-brand/5',
                           'border-coral' => $paymentErrors->has('proof'), 'border-line' => ! $paymentErrors->has('proof')])>
                <x-icon name="upload" class="size-5 text-muted" />
                <span class="font-medium text-brand-dark">Choose file</span>
                <span class="truncate text-xs text-muted" data-file-names>PDF or image · max 10 MB</span>
                <input type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*" class="sr-only" data-file-input>
            </label>
        </div>
    </div>

    <div class="mt-5 flex flex-wrap justify-end gap-3">
        <button type="button" data-toggle="#payment-panel" class="btn-secondary py-2.5">Cancel</button>
        <button type="submit" class="btn-primary py-2.5">Save Payment</button>
    </div>
</form>

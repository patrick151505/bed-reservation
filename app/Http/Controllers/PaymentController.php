<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Quotation;
use App\Services\QuotationHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Payments received against accepted bookings. Each payment updates the booking's amount_paid,
 * which the client balance, overdue list and dashboard read from.
 */
class PaymentController extends Controller
{
    public function __construct(private QuotationHistory $history) {}

    /** Balances: bookings still owing (or overdue / paid), and the payments received. */
    public function index(Request $request): View
    {
        $tab = in_array($request->tab, ['outstanding', 'overdue', 'paid', 'payments'], true) ? $request->tab : 'outstanding';
        $search = $request->string('search')->trim()->value();
        $clientIds = $search !== '' ? \App\Models\Client::where('name', 'like', "%{$search}%")->limit(500)->pluck('id') : null;
        $today = today()->toDateString();

        $booked = fn () => Quotation::query()->whereIn('status', Quotation::BOOKED_STATUSES)
            ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds));

        // Totals across everything matching the search (not just this page).
        $totals = $booked()->selectRaw('COALESCE(SUM(CASE WHEN total > amount_paid THEN total - amount_paid ELSE 0 END), 0) AS outstanding')
            ->selectRaw('COALESCE(SUM(CASE WHEN total > amount_paid AND due_date < ? THEN total - amount_paid ELSE 0 END), 0) AS overdue', [$today])
            ->selectRaw('SUM(CASE WHEN total > amount_paid THEN 1 ELSE 0 END) AS open_count')
            ->selectRaw('SUM(CASE WHEN total > amount_paid AND due_date < ? THEN 1 ELSE 0 END) AS overdue_count', [$today])
            ->first();
        $totals->collected_month = (float) Payment::where('paid_at', '>=', today()->startOfMonth()->toDateString())
            ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds))->sum('amount');

        if ($tab === 'payments') {
            $rows = Payment::query()
                ->with(['client:id,name', 'quotation:id,quote_no', 'recorder:id,name'])
                ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds))
                ->orderByDesc('paid_at')->orderByDesc('id')
                ->fastPaginate();
        } else {
            $rows = $booked()
                ->with('client:id,name')
                ->when($tab === 'outstanding', fn ($q) => $q->whereColumn('total', '>', 'amount_paid'))
                ->when($tab === 'overdue', fn ($q) => $q->whereColumn('total', '>', 'amount_paid')->where('due_date', '<', $today))
                ->when($tab === 'paid', fn ($q) => $q->whereColumn('total', '<=', 'amount_paid'))
                ->when($tab === 'paid', fn ($q) => $q->orderByDesc('due_date'), fn ($q) => $q->orderBy('due_date'))
                ->orderBy('id')
                ->fastPaginate();
        }

        return view('payments.index', compact('tab', 'rows', 'totals', 'search'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['quotation_id' => ['required', 'integer']]);

        return DB::transaction(function () use ($request) {
            $quotation = Quotation::whereKey($request->integer('quotation_id'))->lockForUpdate()->first();

            if (! $quotation || $quotation->status !== 'accepted') {
                return back()->withErrors(['quotation_id' => 'Pick an accepted booking.'], 'payment')->withInput()->with('open_payment', true);
            }

            $balance = $quotation->balance();
            if ($balance <= 0) {
                return back()->with('error', "{$quotation->quote_no} is already fully paid.");
            }

            $data = $request->validateWithBag('payment', [
                'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$balance],
                'paid_at' => ['required', 'date', 'before_or_equal:today'],
                'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
                'reference' => ['nullable', 'string', 'max:100'],
                'notes' => ['nullable', 'string', 'max:500'],
                'proof' => Payment::FILE_RULES,
            ], [
                'amount.max' => 'The amount is more than the balance of '.money($balance).'.',
                'paid_at.before_or_equal' => 'The payment date cannot be in the future.',
                'proof.mimes' => 'The proof must be a PDF or an image (JPG, PNG, WebP).',
                'proof.max' => 'The proof file must be 10 MB or smaller.',
            ]);

            $payment = new Payment($data + ['client_id' => $quotation->client_id, 'quotation_id' => $quotation->id, 'recorded_by' => $request->user()->id]);
            if ($file = $request->file('proof')) {
                $payment->forceFill([
                    'proof_path' => $file->store("payments/{$quotation->client_id}", Payment::DISK),
                    'proof_name' => $file->getClientOriginalName(),
                    'proof_mime' => $file->getMimeType() ?? 'application/octet-stream',
                ]);
            }
            $payment->save();
            $quotation->refreshAmountPaid();

            $this->history->log($quotation, 'payment', 'Payment received: '.money($payment->amount).' · '.$payment->methodLabel()
                .($payment->reference ? " · Ref {$payment->reference}" : '')
                .' · balance '.money($quotation->balance()), $request->user()->id);

            return back()->with('success', 'Payment of '.money($payment->amount).' recorded for '.$quotation->quote_no
                .($quotation->balance() > 0 ? '. Balance: '.money($quotation->balance()).'.' : '. Fully paid.'));
        });
    }

    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        DB::transaction(function () use ($request, $payment) {
            $quotation = Quotation::withTrashed()->lockForUpdate()->findOrFail($payment->quotation_id);
            $payment->delete();
            $quotation->refreshAmountPaid();

            $this->history->log($quotation, 'payment', 'Payment removed: '.money($payment->amount).' on '.$payment->paid_at->format('M d, Y')
                .' · balance '.money($quotation->balance()), $request->user()->id);
        });

        return back()->with('success', 'Payment of '.money($payment->amount).' removed.');
    }

    /** Proof of payment (receipt, deposit slip); private files, logged-in admins only. */
    public function proof(Request $request, Payment $payment)
    {
        $disk = Storage::disk(Payment::DISK);
        abort_unless($payment->proof_path && $disk->exists($payment->proof_path), 404, 'File not found.');

        return $request->boolean('download')
            ? $disk->download($payment->proof_path, $payment->proof_name)
            : $disk->response($payment->proof_path, $payment->proof_name, [
                'Content-Type' => $payment->proof_mime,
                'X-Content-Type-Options' => 'nosniff',
            ]);
    }
}

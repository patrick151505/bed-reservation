<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\PricingTier;
use App\Models\Product;
use App\Models\Quotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $clients = Client::query()
            ->withCount(['productPrices', 'addresses'])
            ->with(['defaultAddress', 'pricingTier'])
            ->when($request->balance === 'owing', fn ($q) => $q->owing())
            ->when($request->balance === 'overdue', fn ($q) => $q->owing(overdueOnly: true))
            ->when($request->integer('tier'), fn ($q, $tier) => $q->where('pricing_tier_id', $tier))
            ->search($request->string('search')->trim()->value())
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->fastPaginate();
        Client::attachBalances($clients);

        $tiers = PricingTier::orderBy('name')->get();

        return view('clients.index', compact('clients', 'tiers'));
    }

    public function create(): View
    {
        return view('clients.create', [
            'client' => new Client(['is_active' => true, 'term_days' => Client::DEFAULT_TERM_DAYS]),
            'tiers' => PricingTier::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $client = DB::transaction(function () use ($data, $request) {
            $client = Client::create($data);
            $client->syncAddresses($request->input('addresses', []), $request->input('default_address'));

            return $client;
        });

        return redirect()->route('clients.show', $client)->with('success', "Client \"{$client->name}\" created.");
    }

    public function show(Client $client): View
    {
        $client->load(['productPrices', 'addresses', 'pricingTier']);
        Client::attachBalances([$client]);
        $balance = $client;
        $owing = $client->quotations()->whereIn('status', Quotation::BOOKED_STATUSES)->whereColumn('total', '>', 'amount_paid')
            ->orderBy('due_date')->orderBy('id')->get(['id', 'quote_no', 'client_id', 'status', 'start_date', 'end_date', 'due_date', 'total', 'amount_paid']);
        $payments = $client->payments()->with('quotation:id,quote_no', 'recorder:id,name')
            ->orderByDesc('paid_at')->orderByDesc('id')->fastPaginate(\App\Support\Pagination::perPage(10), 'payments_page');
        $quotations = $client->quotations()->withSum('items as beds', 'quantity')->latest()->orderByDesc('id')->fastPaginate(\App\Support\Pagination::perPage(10));
        $quotationCount = $client->quotations()->count();
        $products = Product::orderBy('name')->get();

        return view('clients.show', compact('client', 'products', 'quotations', 'quotationCount', 'balance', 'owing', 'payments'));
    }

    public function edit(Client $client): View
    {
        $client->load('addresses');

        return view('clients.edit', [
            'client' => $client,
            'tiers' => PricingTier::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($client, $data, $request) {
            $client->update($data);
            $client->syncAddresses($request->input('addresses', []), $request->input('default_address'));
        });

        return redirect()->route('clients.show', $client)->with('success', 'Client updated.');
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->delete();

        return redirect()->route('clients.index')->with('success', "Client \"{$client->name}\" deleted.");
    }

    /**
     * Save special daily prices. An empty field means "use the product's base price".
     */
    public function updatePrices(Request $request, Client $client): RedirectResponse
    {
        $prices = $request->validate([
            'prices' => ['array'],
            'prices.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ])['prices'] ?? [];

        $validIds = Product::whereIn('id', array_keys($prices))->pluck('id')->all();

        DB::transaction(function () use ($client, $prices, $validIds) {
            foreach ($validIds as $productId) {
                $price = $prices[$productId];

                if ($price === null || $price === '') {
                    $client->productPrices()->where('product_id', $productId)->delete();
                } else {
                    $client->productPrices()->updateOrCreate(['product_id' => $productId], ['price' => $price]);
                }
            }
        });

        return back()->with('success', 'Special pricing saved.');
    }

    private function validated(Request $request): array
    {
        // Ignore address rows the user left completely empty.
        $request->merge(['addresses' => array_filter(
            (array) $request->input('addresses', []),
            fn ($row) => is_array($row) && collect($row)->except('id')->filter(fn ($v) => filled($v))->isNotEmpty(),
        )]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'pricing_tier_id' => ['nullable', 'integer', 'exists:pricing_tiers,id'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'addresses' => ['array', 'max:50'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.label' => ['required', 'string', 'max:100'],
            'addresses.*.address' => ['required', 'string', 'max:1000'],
            'addresses.*.contact_person' => ['nullable', 'string', 'max:255'],
            'addresses.*.phone' => ['nullable', 'string', 'max:50'],
            'default_address' => ['nullable'],
        ], [
            'addresses.*.label.required' => 'Each address needs a label (e.g. Main Hotel).',
            'addresses.*.address.required' => 'Each address needs the full address.',
        ]);

        unset($data['addresses'], $data['default_address']);
        $data['is_active'] = $request->boolean('is_active');
        $data['term_days'] ??= Client::DEFAULT_TERM_DAYS; // blank = the default 30 days

        return $data;
    }
}

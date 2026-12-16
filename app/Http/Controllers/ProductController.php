<?php

namespace App\Http\Controllers;

use App\Models\BedMovementItem;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->search($request->string('search')->trim()->value())
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->fastPaginate();

        $totals = Product::selectRaw('COALESCE(SUM(total_quantity),0) as total, COALESCE(SUM(maintenance_quantity),0) as maintenance, COUNT(*) as types')
            ->first();

        return view('products.index', compact('products', 'totals'));
    }

    public function create(): View
    {
        return view('products.create', [
            'product' => new Product(['is_active' => true, 'buffer_days' => 1]),
            'warehouses' => Warehouse::active()->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $start = $request->validate([
            'initial_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'initial_warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('is_active', true)],
        ]);
        $initial = (int) ($start['initial_quantity'] ?? 0);

        $product = DB::transaction(function () use ($data, $initial, $start, $request) {
            $product = Product::create($data);

            if ($initial > 0) {
                $product->adjustStock('add', $initial, 'Initial stock', $request->user()->id, $start['initial_warehouse_id'] ?? null);
            }

            return $product;
        });

        return redirect()->route('products.show', $product)->with('success', "Product \"{$product->name}\" created.");
    }

    public function show(Product $product): View
    {
        $history = $product->stockAdjustments()->with('user', 'warehouse', 'toWarehouse', 'quotation:id,quote_no')->orderByDesc('id')->fastPaginate();

        $warehouses = Warehouse::active()->orderByDesc('is_default')->orderBy('name')->get();
        $stocks = $product->warehouseStocks()->with('warehouse')->get()->keyBy('warehouse_id');

        // Bookings that have this bed type out at a client right now.
        $out = BedMovementItem::outstanding([$product->id]);
        $atClients = Quotation::with('client:id,name')->whereIn('id', $out->pluck('quotation_id'))->get()
            ->map(fn (Quotation $q) => ['quotation' => $q, 'beds' => $out->firstWhere('quotation_id', $q->id)->outstanding])
            ->sortBy(fn ($row) => $row['quotation']->end_date)->values();

        return view('products.show', compact('product', 'warehouses', 'stocks', 'atClients', 'history'));
    }

    public function edit(Product $product): View
    {
        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($this->validated($request, $product));

        return redirect()->route('products.show', $product)->with('success', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return redirect()->route('products.index')->with('success', "Product \"{$product->name}\" deleted.");
    }

    public function adjustStock(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Product::ADJUSTMENT_TYPES))],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'to_warehouse_id' => ['nullable', 'required_if:type,transfer', 'different:warehouse_id', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $product->adjustStock($data['type'], (int) $data['quantity'], $data['reason'] ?? null, $request->user()->id,
                (int) $data['warehouse_id'], isset($data['to_warehouse_id']) ? (int) $data['to_warehouse_id'] : null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        return back()->with('success', 'Stock updated.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:30', Rule::unique('products', 'sku')->ignore($product)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'buffer_days' => ['required', 'integer', 'min:0', 'max:30'],
        ]);

        $data['sku'] = strtoupper($data['sku']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

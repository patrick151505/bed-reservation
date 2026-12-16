<?php

namespace App\Http\Controllers;

use App\Models\PricingTier;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PricingTierController extends Controller
{
    public function index(): View
    {
        $tiers = PricingTier::withCount('clients')->orderBy('name')->orderBy('id')->fastPaginate(\App\Support\Pagination::perPage(25));

        return view('pricing-tiers.index', compact('tiers'));
    }

    public function create(): View
    {
        return view('pricing-tiers.create', [
            'tier' => new PricingTier(['adjustment_type' => 'fixed', 'direction' => 'discount', 'color' => 'gray', 'is_active' => true]),
            'products' => Product::active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tier = PricingTier::create($this->validated($request));

        return redirect()->route('pricing-tiers.show', $tier)->with('success', "Pricing tier \"{$tier->name}\" created.");
    }

    public function show(PricingTier $pricingTier): View
    {
        return view('pricing-tiers.show', [
            'tier' => $pricingTier,
            'products' => Product::active()->orderBy('name')->get(),
            'clients' => $pricingTier->clients()->orderBy('name')->orderBy('id')->fastPaginate(),
        ]);
    }

    public function edit(PricingTier $pricingTier): View
    {
        return view('pricing-tiers.edit', [
            'tier' => $pricingTier,
            'products' => Product::active()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, PricingTier $pricingTier): RedirectResponse
    {
        $pricingTier->update($this->validated($request, $pricingTier));

        return redirect()->route('pricing-tiers.show', $pricingTier)->with('success', 'Pricing tier updated.');
    }

    public function destroy(PricingTier $pricingTier): RedirectResponse
    {
        $count = $pricingTier->clients()->count();
        $pricingTier->delete(); // clients fall back to base / special prices (FK is nullOnDelete)

        return redirect()->route('pricing-tiers.index')->with('success',
            "Pricing tier \"{$pricingTier->name}\" deleted.".($count ? " {$count} client(s) untagged." : ''));
    }

    private function validated(Request $request, ?PricingTier $tier = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('pricing_tiers', 'name')->ignore($tier)],
            'description' => ['nullable', 'string', 'max:255'],
            'adjustment_type' => ['required', Rule::in(['fixed', 'percent'])],
            'direction' => ['required', Rule::in(['discount', 'markup'])],
            'value' => ['required', 'numeric', 'min:0', 'max:9999999999',
                Rule::when($request->adjustment_type === 'percent' && $request->direction === 'discount', ['max:100'])],
            'color' => ['required', Rule::in([...array_keys(PricingTier::COLORS), 'custom'])],
            'custom_color' => ['nullable', 'required_if:color,custom', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'value.max' => 'A percentage discount cannot be more than 100%.',
            'custom_color.regex' => 'Pick a colour, e.g. #e11d48.',
            'custom_color.required_if' => 'Pick a custom colour.',
        ]);

        if ($data['color'] === 'custom') {
            $data['color'] = strtolower($data['custom_color']);
        }
        unset($data['custom_color']);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\BedMovement;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(): View
    {
        $warehouses = Warehouse::withSum('stocks as beds', 'quantity')
            ->withSum('stocks as in_maintenance', 'maintenance_quantity')
            ->orderByDesc('is_default')->orderBy('name')->orderBy('id')->fastPaginate();

        return view('warehouses.index', compact('warehouses'));
    }

    public function create(): View
    {
        return view('warehouses.create', ['warehouse' => new Warehouse(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $warehouse = Warehouse::create($this->validated($request));
        if ($request->boolean('is_default') || ! Warehouse::where('is_default', true)->exists()) {
            $warehouse->makeDefault();
        }

        return redirect()->route('warehouses.index')->with('success', "Warehouse \"{$warehouse->name}\" created.");
    }

    public function edit(Warehouse $warehouse): View
    {
        return view('warehouses.edit', compact('warehouse'));
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $this->validated($request, $warehouse);

        if ($warehouse->is_default && ! $data['is_active']) {
            return back()->withInput()->withErrors(['is_active' => 'The default warehouse must stay active. Make another warehouse the default first.']);
        }

        $warehouse->update($data);
        if ($request->boolean('is_default')) {
            $warehouse->makeDefault();
        }

        return redirect()->route('warehouses.index')->with('success', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        if ($warehouse->is_default) {
            return back()->with('error', 'The default warehouse cannot be deleted.');
        }
        if ($warehouse->stocks()->where('quantity', '>', 0)->exists()) {
            return back()->with('error', "\"{$warehouse->name}\" still has beds. Move them to another warehouse first (Products → Stock Adjustment → Move).");
        }
        if (BedMovement::where('warehouse_id', $warehouse->id)->exists()) {
            $warehouse->update(['is_active' => false]);

            return redirect()->route('warehouses.index')->with('success', "\"{$warehouse->name}\" has delivery history, so it was set to inactive instead of deleted.");
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('success', "Warehouse \"{$warehouse->name}\" deleted.");
    }

    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('warehouses', 'code')->ignore($warehouse)],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

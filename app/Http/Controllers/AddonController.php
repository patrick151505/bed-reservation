<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AddonController extends Controller
{
    public function index(): View
    {
        return view('addons.index', ['addons' => Addon::orderBy('name')->orderBy('id')->fastPaginate()]);
    }

    public function create(): View
    {
        return view('addons.create', ['addon' => new Addon(['charge_type' => 'flat', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $addon = Addon::create($this->validated($request));

        return redirect()->route('addons.index')->with('success', "Add-on \"{$addon->name}\" created.");
    }

    public function edit(Addon $addon): View
    {
        return view('addons.edit', compact('addon'));
    }

    public function update(Request $request, Addon $addon): RedirectResponse
    {
        $addon->update($this->validated($request));

        return redirect()->route('addons.index')->with('success', 'Add-on updated.');
    }

    public function destroy(Addon $addon): RedirectResponse
    {
        $addon->delete(); // existing quotations keep their copied name & price

        return redirect()->route('addons.index')->with('success', "Add-on \"{$addon->name}\" deleted.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'charge_type' => ['required', Rule::in(array_keys(Addon::CHARGE_TYPES))],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

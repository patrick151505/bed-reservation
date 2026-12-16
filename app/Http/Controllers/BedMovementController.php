<?php

namespace App\Http\Controllers;

use App\Models\BedMovement;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Services\BedTracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Record deliveries to and returns from a client for an accepted booking. */
class BedMovementController extends Controller
{
    public function __construct(private readonly BedTracking $tracking) {}

    public function store(Request $request, Quotation $quotation): RedirectResponse
    {
        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(BedMovement::TYPES))],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'moved_at' => ['nullable', 'date', 'before_or_equal:'.now()->addDay()->toDateTimeString()],
            'handled_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => QuotationAttachment::FILE_RULES,
            'items' => ['required', 'array'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.good' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.damaged' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.lost' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'warehouse_id.required' => $type === 'return' ? 'Choose the warehouse the beds go back to.' : 'Choose the warehouse the beds leave from.',
            'moved_at.before_or_equal' => 'The date can\'t be in the future.',
        ]);

        $meta = [
            'moved_at' => isset($data['moved_at']) ? Carbon::parse($data['moved_at']) : now(),
            'handled_by' => $data['handled_by'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
        $files = $request->file('files', []);
        $userId = $request->user()->id;

        try {
            if ($data['type'] === 'delivery') {
                $quantities = collect($data['items'])->map(fn ($row) => (int) ($row['quantity'] ?? 0))->all();
                $this->tracking->deliver($quotation, (int) $data['warehouse_id'], $quantities, $meta, $files, $userId);
            } else {
                $this->tracking->receive($quotation, (int) $data['warehouse_id'], $data['items'], $meta, $files, $userId);
            }
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['movement' => $e->getMessage()])->with('open_movement', $data['type']);
        }

        return back()->with('success', $data['type'] === 'delivery' ? 'Dispatch recorded.' : 'Return recorded.');
    }

    public function destroy(Request $request, Quotation $quotation, BedMovement $movement): RedirectResponse
    {
        abort_unless($movement->quotation_id === $quotation->id, 404);

        try {
            $this->tracking->undo($movement, $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$movement->label()} undone. Stock is back to how it was.");
    }
}

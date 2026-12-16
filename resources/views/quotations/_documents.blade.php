{{-- P.O. / S.O. numbers and their files. Editable only while the quotation is accepted. --}}
@php
    $canEditDocs = ($quotation->status === 'accepted') && auth()->user()->can('office');
    $docErrors = $errors->hasAny(['po_number', 'so_number', 'type', 'files', 'files.*']) && ! $quotation->isEditable()
        && ! in_array(old('type'), ['delivery', 'return'], true) && ! session('open_movement');
    $grouped = $quotation->attachments->whereNull('bed_movement_id')->groupBy('type');
@endphp

<div class="card">
    <div class="mb-4 flex items-center justify-between gap-3">
        <h2 class="flex items-center gap-2 font-semibold"><x-icon name="paperclip" class="size-5 text-muted" /> Booking Documents</h2>
        @if ($canEditDocs)
            <button type="button" data-toggle="#documents-panel" class="btn-secondary px-3 py-1.5 text-xs">
                <x-icon name="pencil" class="size-4" /> Update
            </button>
        @endif
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach (['po' => 'Purchase Order (P.O.)', 'so' => 'Sales Order (S.O.)'] as $type => $title)
            <div class="rounded-xl border border-line p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-muted">{{ $title }}</p>
                <p class="mt-1 text-lg font-semibold">{{ $quotation->{$type.'_number'} ?: '—' }}</p>

                <ul class="mt-3 space-y-2">
                    @forelse ($grouped->get($type, collect()) as $file)
                        @include('quotations._attachment-row', ['file' => $file])
                    @empty
                        <li class="text-sm text-muted">No file attached.</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>

    @if ($grouped->has('other'))
        <p class="mb-2 mt-5 text-xs font-medium uppercase tracking-wide text-muted">Other files</p>
        <ul class="grid gap-2 md:grid-cols-2">
            @foreach ($grouped->get('other') as $file)
                @include('quotations._attachment-row', ['file' => $file])
            @endforeach
        </ul>
    @endif

    @if ($canEditDocs)
        <form id="documents-panel" method="POST" action="{{ route('quotations.documents', $quotation) }}" enctype="multipart/form-data"
              @class(['mt-5 border-t border-line pt-5', 'hidden' => ! $docErrors])>
            @csrf
            @method('PUT')

            @if ($docErrors)
                <ul class="mb-4 list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                    @foreach (collect($errors->all())->unique() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">P.O. number</label>
                    <input name="po_number" required maxlength="100" value="{{ old('po_number', $quotation->po_number) }}" class="input py-2.5">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">S.O. number</label>
                    <input name="so_number" required maxlength="100" value="{{ old('so_number', $quotation->so_number) }}" class="input py-2.5">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">Add files as</label>
                    <select name="type" class="input py-2.5">
                        @foreach (\Illuminate\Support\Arr::only(\App\Models\QuotationAttachment::TYPES, \App\Models\QuotationAttachment::DOCUMENT_TYPES) as $value => $label)
                            <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">Files (optional)</label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border-2 border-dashed border-line px-4 py-2.5 text-sm transition hover:border-brand hover:bg-brand/5">
                        <x-icon name="upload" class="size-5 text-muted" />
                        <span class="truncate text-muted" data-file-names>PDF or image · max 10 MB</span>
                        <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*" class="sr-only" data-file-input>
                    </label>
                </div>
            </div>

            <p class="mt-3 text-xs text-muted">To replace a P.O. or S.O. file, upload the new one first, then delete the old one.</p>

            <div class="mt-4 flex justify-end gap-3">
                <button type="button" data-toggle="#documents-panel" class="btn-secondary py-2.5">Cancel</button>
                <button type="submit" class="btn-primary py-2.5">Save Documents</button>
            </div>
        </form>
    @endif
</div>

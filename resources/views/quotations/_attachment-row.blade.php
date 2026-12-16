@php $url = route('quotations.attachments.show', [$quotation, $file]); @endphp
<li class="flex items-center gap-3 rounded-xl bg-surface p-2">
    <a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg bg-panel ring-1 ring-line">
        @if ($file->isImage())
            <img src="{{ $url }}" alt="" loading="lazy" class="size-full object-cover">
        @else
            <span class="text-[10px] font-bold text-coral">PDF</span>
        @endif
    </a>
    <div class="min-w-0 flex-1">
        <a href="{{ $url }}" target="_blank" rel="noopener" class="block truncate text-sm font-medium hover:text-brand-dark" title="{{ $file->original_name }}">{{ $file->original_name }}</a>
        <p class="text-xs text-muted">{{ $file->humanSize() }} · {{ $file->created_at->format('M j, Y') }}@if ($file->uploader) · {{ $file->uploader->name }}@endif</p>
    </div>
    <a href="{{ $url }}?download=1" class="rounded-lg p-1.5 text-muted hover:bg-panel hover:text-ink" title="Download">
        <x-icon name="download" class="size-4" />
    </a>
    @if ($quotation->status === 'accepted' && auth()->user()->can('office'))
        <form method="POST" action="{{ route('quotations.attachments.destroy', [$quotation, $file]) }}"
              onsubmit="return confirm('Delete {{ addslashes($file->original_name) }}?')">
            @csrf
            @method('DELETE')
            <button class="rounded-lg p-1.5 text-muted hover:bg-coral/10 hover:text-coral" title="Delete"><x-icon name="trash" class="size-4" /></button>
        </form>
    @endif
</li>

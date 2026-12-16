<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class QuotationAttachment extends Model
{
    public const TYPES = [
        'po' => 'Purchase Order',
        'so' => 'Sales Order',
        'other' => 'Other',
        'delivery' => 'Dispatch receipt',
        'return' => 'Return receipt',
    ];

    /** Types an admin can pick in the Booking Documents card (delivery/return files belong to a movement). */
    public const DOCUMENT_TYPES = ['po', 'so', 'other'];

    public const DISK = 'local'; // storage/app/private — never publicly reachable

    /** Allowed uploads: images or PDF, max 10 MB. */
    public const FILE_RULES = ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];

    protected $fillable = ['bed_movement_id', 'type', 'original_name', 'path', 'mime_type', 'size', 'uploaded_by'];

    protected static function booted(): void
    {
        static::deleted(fn (self $file) => Storage::disk(self::DISK)->delete($file->path));
    }

    public static function store(Quotation $quotation, UploadedFile $file, string $type, ?int $userId, ?int $movementId = null): self
    {
        $path = $file->store("quotations/{$quotation->id}", self::DISK);

        return $quotation->attachments()->create([
            'bed_movement_id' => $movementId,
            'type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
            'uploaded_by' => $userId,
        ]);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576
            ? round($this->size / 1048576, 1).' MB'
            : max(1, round($this->size / 1024)).' KB';
    }
}

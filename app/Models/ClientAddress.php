<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientAddress extends Model
{
    protected $fillable = ['label', 'address', 'contact_person', 'phone', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Google Maps search link for this address (no API key needed). */
    public function mapUrl(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.urlencode($this->address);
    }
}

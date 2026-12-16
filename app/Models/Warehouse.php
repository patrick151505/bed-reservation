<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['code', 'name', 'address', 'contact_person', 'phone', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** The warehouse used when none is chosen (e.g. starting stock of a new product). */
    public static function defaultId(): int
    {
        return static::where('is_default', true)->value('id')
            ?? static::active()->orderBy('id')->value('id')
            ?? static::create(['code' => 'MAIN', 'name' => 'Main Warehouse', 'is_default' => true])->id;
    }

    /** Make this the only default warehouse. */
    public function makeDefault(): void
    {
        static::whereKeyNot($this->id)->update(['is_default' => false]);
        $this->forceFill(['is_default' => true, 'is_active' => true])->save();
    }

    public function mapUrl(): ?string
    {
        return $this->address ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($this->address) : null;
    }
}

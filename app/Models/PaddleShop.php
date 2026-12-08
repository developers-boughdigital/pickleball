<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** An Australian shop, or a brand's own store, that sells paddles. */
class PaddleShop extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected static function booted(): void
    {
        static::saving(function (self $shop) {
            $shop->slug = $shop->slug ?: Str::slug($shop->name);
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(PaddleBrand::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PaddlePrice::class, 'shop_id');
    }

    public function isBrandStore(): bool
    {
        return $this->brand_id !== null;
    }

    /** "Brand store, QLD" or "Australian shop" */
    public function kind(): string
    {
        return ($this->isBrandStore() ? 'Brand store' : 'Australian shop').($this->location ? ", {$this->location}" : '');
    }

    /** "Code DINK10: 10% off" */
    public function promo(): ?string
    {
        return $this->promo_code ? "Code {$this->promo_code}".($this->promo_text ? ": {$this->promo_text}" : '') : null;
    }
}

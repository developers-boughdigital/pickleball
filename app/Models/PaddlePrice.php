<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one shop charges for one paddle, and when we last checked. */
class PaddlePrice extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'in_stock' => 'boolean', 'on_sale' => 'boolean', 'checked_at' => 'date'];
    }

    public function paddle(): BelongsTo
    {
        return $this->belongsTo(Paddle::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(PaddleShop::class);
    }

    /** The paddle's maker sells it here itself. */
    public function isBrandStore(): bool
    {
        return $this->shop?->brand_id !== null && $this->shop->brand_id === $this->paddle?->brand_id;
    }
}

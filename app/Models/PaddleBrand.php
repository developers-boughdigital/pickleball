<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PaddleBrand extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_australian' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $brand) {
            $brand->slug = $brand->slug ?: Str::slug($brand->name);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function paddles(): HasMany
    {
        return $this->hasMany(Paddle::class, 'brand_id');
    }

    public function shops(): HasMany
    {
        return $this->hasMany(PaddleShop::class, 'brand_id');
    }
}

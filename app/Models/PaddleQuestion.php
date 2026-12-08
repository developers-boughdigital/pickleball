<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A player's question about a paddle. It shows once our team has answered and published it. */
class PaddleQuestion extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }

    public function paddle(): BelongsTo
    {
        return $this->belongsTo(Paddle::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

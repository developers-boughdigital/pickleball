<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaddleGuideItem extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    public function guide(): BelongsTo
    {
        return $this->belongsTo(PaddleGuide::class, 'paddle_guide_id');
    }

    public function paddle(): BelongsTo
    {
        return $this->belongsTo(Paddle::class);
    }
}

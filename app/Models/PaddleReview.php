<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A player's own review of a paddle. Checked by our team before it shows. */
class PaddleReview extends Model
{
    /** How long they've used it. */
    public const USED_FOR = [
        'weeks' => 'A few weeks',
        'months' => '1 to 6 months',
        'half-year' => '6 to 12 months',
        'years' => 'Over a year',
    ];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'published' => 'boolean'];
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

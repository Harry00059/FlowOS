<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FlowIntentAction extends Model
{
    public $timestamps = false;

    protected $table = 'flow_intent_actions';

    protected $guarded = [];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<FlowIntent, $this>
     */
    public function flowIntent(): BelongsTo
    {
        return $this->belongsTo(FlowIntent::class);
    }
}

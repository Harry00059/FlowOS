<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FlowIntent extends Model
{
    protected $table = 'flow_intents';

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'parsed_payload' => 'array',
        'confidence' => 'float',
    ];

    /**
     * @return HasMany<FlowIntentAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(FlowIntentAction::class);
    }
}

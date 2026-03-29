<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FlowLogosLog extends Model
{
    protected $table = 'flowlogos_logs';

    protected $guarded = [];

    protected $casts = [
        'unknown_words' => 'array',
        'meta' => 'array',
    ];
}

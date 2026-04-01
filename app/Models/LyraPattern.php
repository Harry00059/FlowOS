<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $pattern_key
 * @property int $occurrence_count
 * @property Carbon $last_seen_at
 * @property float $stability_score
 */
final class LyraPattern extends Model
{
    public $timestamps = false;

    protected $table = 'lyra_patterns';

    protected $fillable = [
        'pattern_key',
        'occurrence_count',
        'last_seen_at',
        'stability_score',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurrence_count' => 'integer',
            'last_seen_at' => 'datetime',
            'stability_score' => 'float',
        ];
    }
}

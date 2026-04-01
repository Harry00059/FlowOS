<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $signal_key
 * @property int $count
 * @property float $weight
 * @property string $severity
 * @property float $decay_factor
 * @property Carbon|null $last_updated_at
 * @property float $signal_confidence
 * @property Carbon $last_seen_at
 */
final class LyraSignal extends Model
{
    public $timestamps = false;

    protected $table = 'lyra_signals';

    protected $fillable = [
        'signal_key',
        'count',
        'weight',
        'severity',
        'decay_factor',
        'last_updated_at',
        'signal_confidence',
        'last_seen_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'count' => 'integer',
            'last_seen_at' => 'datetime',
            'last_updated_at' => 'datetime',
        ];
    }
}

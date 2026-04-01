<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property float $reliability_score
 * @property float $failure_density
 * @property float $workflow_stability
 * @property float $activity_score
 * @property Carbon $recorded_at
 */
final class LyraScoreSnapshot extends Model
{
    public $timestamps = false;

    protected $table = 'lyra_score_snapshots';

    protected $fillable = [
        'reliability_score',
        'failure_density',
        'workflow_stability',
        'activity_score',
        'recorded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }
}

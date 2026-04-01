<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string|null $flow_trace_id
 * @property string $event_type
 * @property int|null $sequence_no
 * @property string|null $parent_event_id
 * @property string $source
 * @property string $confidence
 * @property array<string, mixed>|null $outputs_small
 * @property array<string, mixed>|null $outputs_full
 * @property string $intent
 * @property string|null $entity
 * @property int|null $entity_id
 * @property string $actor_type
 * @property int|null $actor_id
 * @property array<string, mixed> $inputs
 * @property array<string, mixed> $outputs
 * @property string $execution_status
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 */
final class LyraEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $table = 'lyra_events';

    protected $fillable = [
        'id',
        'flow_trace_id',
        'event_type',
        'sequence_no',
        'parent_event_id',
        'source',
        'confidence',
        'outputs_small',
        'outputs_full',
        'intent',
        'entity',
        'entity_id',
        'actor_type',
        'actor_id',
        'inputs',
        'outputs',
        'execution_status',
        'metadata',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence_no' => 'integer',
            'entity_id' => 'integer',
            'actor_id' => 'integer',
            'inputs' => 'array',
            'outputs' => 'array',
            'outputs_small' => 'array',
            'outputs_full' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (LyraEvent $event): void {
            if ($event->id === null || $event->id === '') {
                $event->id = (string) Str::uuid();
            }
        });
    }

    /**
     * Prefer full structured payload when present (v3 column); fall back to legacy `outputs`.
     *
     * @return array<string, mixed>
     */
    public function resolvedFullOutputs(): array
    {
        if (is_array($this->outputs_full) && $this->outputs_full !== []) {
            return $this->outputs_full;
        }

        return is_array($this->outputs) ? $this->outputs : [];
    }
}

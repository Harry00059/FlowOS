<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

/**
 * Immutable description of what the DB layer should reflect after a mutating execution.
 *
 * @phpstan-type OutcomeArray array{
 *     expected_entities: list<int>,
 *     expected_fields: array<string, mixed>,
 *     allowed_extra_changes: list<string>,
 *     strict_mode: bool,
 *     expects_entity_removal: bool
 * }
 */
final class FlowAegisExpectedOutcome
{
    /**
     * @param  list<int>  $expectedEntities
     * @param  array<string, mixed>  $expectedFields
     * @param  list<string>  $allowedExtraChanges
     */
    public function __construct(
        public readonly array $expectedEntities,
        public readonly array $expectedFields,
        public readonly array $allowedExtraChanges = [],
        public readonly bool $strictMode = false,
        public readonly bool $expectsEntityRemoval = false,
    ) {}

    /**
     * @return OutcomeArray
     */
    public function toArray(): array
    {
        return [
            'expected_entities' => array_values($this->expectedEntities),
            'expected_fields' => $this->expectedFields,
            'allowed_extra_changes' => array_values($this->allowedExtraChanges),
            'strict_mode' => $this->strictMode,
            'expects_entity_removal' => $this->expectsEntityRemoval,
        ];
    }
}

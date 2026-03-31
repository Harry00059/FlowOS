<?php

declare(strict_types=1);

/**
 * Safe action token → canonical action label (used by ActionIntentNormalizer).
 *
 * Manual entries: string canonical or array{canonical: string, auto_learned?: bool}
 * Auto-learned entries use array shape with auto_learned true (never overwrites existing keys).
 */
return [
];

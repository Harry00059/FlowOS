<?php

declare(strict_types=1);

use App\Support\Flow\StatusIntentNormalizer;

return [
    'phrases' => [
        StatusIntentNormalizer::CANONICAL_COMPLETED => [
            'mudichachu', 'mudinjiduchu', 'mudichu', 'mudinjiduchi',
            'mudinju pochu', 'mudinjupochu',
            'hogaya', 'hogaya', 'finish', 'finishpannita', 'finishpanniten',
            'finish panniten', 'finish pannita',
            'ho gaya', 'hogaya', 'finish pannita', 'mudichten', 'mudichiten',
            'work over', 'workover',
            'wrapped',
            'ready for delivery', 'readyfor delivery',
        ],
        StatusIntentNormalizer::CANONICAL_IN_PROGRESS => [
            'iruku', 'irukku', 'irukuuu', 'iruk', 'iruken', 'iruken',
            'nadakuthu', 'nadakudhu', 'pannituiruku', 'pannitu iruku',
            'workinprogress', 'workprogress', 'stillgoing', 'stillon',
        ],
        StatusIntentNormalizer::CANONICAL_PRINTING => [
            'printing', 'otprinting', 'printaguthu', 'printwork',
        ],
    ],
];

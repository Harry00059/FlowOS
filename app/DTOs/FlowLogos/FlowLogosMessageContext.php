<?php

declare(strict_types=1);

namespace App\DTOs\FlowLogos;

final class FlowLogosMessageContext
{
    public function __construct(
        public readonly int $threadId,
        public readonly int $messageId,
        public readonly int $senderId,
        public readonly string $senderRole,
        public readonly string $text,
    ) {}
}

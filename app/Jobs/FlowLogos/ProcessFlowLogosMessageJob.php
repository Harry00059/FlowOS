<?php

declare(strict_types=1);

namespace App\Jobs\FlowLogos;

use App\DTOs\FlowLogos\FlowLogosMessageContext;
use App\Services\FlowLogos\FlowLogosOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessFlowLogosMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly int $threadId,
        private readonly int $messageId,
        private readonly int $senderId,
        private readonly string $senderRole,
        private readonly string $text,
    ) {
        $this->onQueue((string) config('flowlogos.queue', 'flowlogos-core'));
    }

    public function handle(FlowLogosOrchestrator $orchestrator): void
    {
        if (! (bool) config('flowlogos.enabled', false)) {
            return;
        }

        $orchestrator->process(new FlowLogosMessageContext(
            threadId: $this->threadId,
            messageId: $this->messageId,
            senderId: $this->senderId,
            senderRole: $this->senderRole,
            text: $this->text,
        ));
    }
}

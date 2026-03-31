<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Flow\FlowLearningCycle;
use Illuminate\Console\Command;

final class FlowLearningCycleCommand extends Command
{
    protected $signature = 'flow:learning-cycle';

    protected $description = 'Promote eligible learned aliases and run smoke verification (console only; does not call FlowChat from HTTP).';

    public function handle(FlowLearningCycle $flowLearningCycle): int
    {
        $flowLearningCycle->runPromoteAndVerify();
        $this->info('Learning cycle complete. See storage/logs/flow_learning_cycle.json when promotions ran.');

        return self::SUCCESS;
    }
}

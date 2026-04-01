<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Smoke\LyraSmokeTestRunner;
use Illuminate\Console\Command;
use Throwable;

final class LyraSmokeTest extends Command
{
    protected $signature = 'lyra:smoke-test';

    protected $description = 'Run controlled Lyra v4/v5 intelligence smoke scenarios (observe-only test data)';

    public function handle(): int
    {
        $this->info('Running Lyra smoke scenarios (safe inserts + service observation)...');

        try {
            $runner = new LyraSmokeTestRunner;
            $out = $runner->run();
        } catch (Throwable $e) {
            $this->error('Smoke runner crashed: '.$e->getMessage());

            return self::FAILURE;
        }

        $r = $out['results'];
        $pass = static fn (bool $b): string => $b ? 'PASS' : 'FAIL';
        $signalsOk = ($r['signals_detected'] ?? false) && ($r['high_weight_signal'] ?? false);

        $this->newLine();
        $this->line('=== LYRA SMOKE TEST RESULT ===');
        $this->line('Signals: '.$pass($signalsOk));
        $this->line('Fingerprinting: '.$pass($r['fingerprint_detected'] ?? false));
        $this->line('Anomaly Detection: '.$pass($r['anomaly_detected'] ?? false));
        $this->line('Trend Detection: '.$pass($r['trend_generated'] ?? false));
        $this->line('Insights: '.$pass($r['insights_generated'] ?? false));
        $this->line('Predictions: '.$pass($r['predictions_generated'] ?? false));
        $this->line('Explainability: '.$pass($r['explainability'] ?? false));
        $this->line('Deduplication: '.$pass($r['deduplication'] ?? false));

        $overall = ($out['overall_pass'] ?? false) ? 'PASS' : 'FAIL';
        $this->line('Overall: '.$overall);

        if (($out['errors'] ?? []) !== []) {
            $this->newLine();
            $this->warn('Warnings / partial failures:');
            foreach ($out['errors'] as $err) {
                $this->line(' - '.$err);
            }
        }

        return ($out['overall_pass'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Jobs\RecordSecurityAlertJob;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class LoginRiskService
{
    public function fingerprint(Request $request): string
    {
        $ip = (string) $request->ip();
        $ua = (string) $request->userAgent();

        return hash('sha256', mb_strtolower($ip.'|'.$ua));
    }

    /**
     * @return array{score:int,known:bool,requires_approval:bool,blocked:bool,fingerprint:string}
     */
    public function assess(Employee $user, Request $request): array
    {
        $fp = $this->fingerprint($request);
        $key = $this->approvalKey((int) $user->id, $fp);
        $known = Cache::has($key);

        $score = $known ? 5 : 80;
        $threshold = (int) config('security.risk_block_threshold', 90);
        $requiresApproval = ! $known && (bool) config('security.require_new_device_approval', true);
        $blocked = $score >= $threshold;

        return [
            'score' => $score,
            'known' => $known,
            'requires_approval' => $requiresApproval,
            'blocked' => $blocked,
            'fingerprint' => $fp,
        ];
    }

    public function approveDevice(Employee $user, string $fingerprint): void
    {
        Cache::put($this->approvalKey((int) $user->id, $fingerprint), true, now()->addDays((int) config('security.device_approval_ttl_days', 30)));
    }

    public function enforceLoginPolicy(Employee $user, Request $request, bool $trustedDevice): ?string
    {
        $risk = $this->assess($user, $request);

        if ($risk['blocked']) {
            RecordSecurityAlertJob::dispatch('login_blocked_high_risk', [
                'employee_id' => (int) $user->id,
                'ip' => (string) $request->ip(),
                'score' => $risk['score'],
            ]);

            return 'Login blocked due to elevated risk score.';
        }

        if ($risk['requires_approval'] && ! $trustedDevice) {
            RecordSecurityAlertJob::dispatch('login_approval_required', [
                'employee_id' => (int) $user->id,
                'ip' => (string) $request->ip(),
                'fingerprint' => $risk['fingerprint'],
            ]);

            return 'New device/IP detected. Ask an admin for approval or mark this as a trusted device.';
        }

        $this->approveDevice($user, $risk['fingerprint']);

        return null;
    }

    public function isApprovedSession(Employee $user, Request $request): bool
    {
        return Cache::has($this->approvalKey((int) $user->id, $this->fingerprint($request)));
    }

    private function approvalKey(int $userId, string $fingerprint): string
    {
        return "security:approved_device:{$userId}:{$fingerprint}";
    }
}

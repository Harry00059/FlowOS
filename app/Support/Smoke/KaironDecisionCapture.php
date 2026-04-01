<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Services\Kairon\KaironDecisionLogger;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

/**
 * Read-only tap on {@see KaironDecisionLogger} without modifying Kairon code.
 */
final class KaironDecisionCapture
{
    private static bool $hooked = false;

    /** @var list<array<string, mixed>> */
    private array $buffer = [];

    private function __construct() {}

    public static function instance(): self
    {
        static $inst;
        if ($inst === null) {
            $inst = new self;
        }
        if (! self::$hooked) {
            Event::listen(MessageLogged::class, [$inst, 'push']);
            self::$hooked = true;
        }

        return $inst;
    }

    public function reset(): void
    {
        $this->buffer = [];
    }

    public function push(MessageLogged $event): void
    {
        if ($event->message === 'kairon.decision' && is_array($event->context)) {
            $this->buffer[] = $event->context;
        }
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->buffer;
    }

    /** @return array<string, mixed>|null */
    public function last(): ?array
    {
        if ($this->buffer === []) {
            return null;
        }

        return $this->buffer[array_key_last($this->buffer)];
    }
}

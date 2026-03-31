<?php

declare(strict_types=1);

namespace App\Support\Flow;

/**
 * NL + parser token → allowed job status labels (exact match for Kairon / job sheet) + optional canonical enum for logging.
 */
final class StatusIntentNormalizer
{
    public const CANONICAL_COMPLETED = 'COMPLETED';

    public const CANONICAL_CLOSED = 'CLOSED';

    public const CANONICAL_IN_PROGRESS = 'IN_PROGRESS';

    public const CANONICAL_PRINTING = 'PRINTING';

    public const CANONICAL_DESIGNING = 'DESIGNING';

    /** @var array<string, string> Normalized lowercase parser/contract token → exact sst_job_allowed_statuses() label */
    private const TOKEN_TO_SYSTEM = [
        'pending' => 'Pending',
        'inprogress' => 'In Progress',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'complete' => 'Completed',
        'completing' => 'Completed',
        'done' => 'Completed',
        'finished' => 'Completed',
        'finish' => 'Completed',
        'delivered' => 'Delivered',
        'close' => 'Completed',
        'closed' => 'Completed',
        'closing' => 'Completed',
        'cancelled' => 'Cancelled',
        'canceled' => 'Cancelled',
        'ready' => 'Ready',
        'diagnosing' => 'Diagnosing',
        'onhold' => 'On Hold',
        'on_hold' => 'On Hold',
        'hold' => 'On Hold',
        'fixed' => 'Completed',
        'success' => 'Completed',
        'issue' => 'Diagnosing',
        'delayed' => 'On Hold',
        'delay' => 'On Hold',
        'printing' => 'In Progress',
        'printed' => 'In Progress',
        'designing' => 'In Progress',
        'design' => 'In Progress',
        'start' => 'In Progress',
        'started' => 'In Progress',
        'begin' => 'In Progress',
    ];

    public static function mapParserTokenToSystemStatus(?string $parserStatus): ?string
    {
        if ($parserStatus === null) {
            return null;
        }

        $t = mb_strtolower(trim($parserStatus));
        if ($t === '' || $t === '0') {
            return null;
        }

        if (isset(self::TOKEN_TO_SYSTEM[$t])) {
            return self::TOKEN_TO_SYSTEM[$t];
        }

        foreach (sst_job_allowed_statuses() as $label) {
            if (mb_strtolower($label) === $t) {
                return $label;
            }
        }

        return null;
    }

    public static function systemStatusFromCanonical(?string $canonical): ?string
    {
        if ($canonical === null || $canonical === '') {
            return null;
        }

        return match (strtoupper(trim($canonical))) {
            self::CANONICAL_COMPLETED => 'Completed',
            self::CANONICAL_CLOSED => 'Completed',
            self::CANONICAL_IN_PROGRESS => 'In Progress',
            self::CANONICAL_PRINTING, self::CANONICAL_DESIGNING => 'In Progress',
            default => null,
        };
    }

    /**
     * Infer canonical enum from free text (after intent is classified as status update path).
     *
     * @param  list<string>  $flags
     */
    public static function inferCanonicalFromMessage(string $message, array $flags = []): ?string
    {
        if (in_array('negation_unknown', $flags, true)) {
            return null;
        }

        $lower = mb_strtolower($message);
        if (self::messageLooksNegatedForStatus($lower)) {
            return null;
        }

        if (preg_match('/\b(redesigning|designing)\b/u', $lower) || preg_match('/\bdesign\s+job\b/u', $lower)) {
            return self::CANONICAL_DESIGNING;
        }
        if (preg_match('/\b(printing|printed|reprint)\b/u', $lower)) {
            return self::CANONICAL_PRINTING;
        }
        if (preg_match('/\b(complete|completed|completing)\b/u', $lower)) {
            return self::CANONICAL_COMPLETED;
        }
        if (preg_match('/\b(done|finished|finish)\b/u', $lower)) {
            return self::CANONICAL_COMPLETED;
        }
        if (preg_match('/\b(close|closed|closing)\b/u', $lower)) {
            return self::CANONICAL_CLOSED;
        }
        if (preg_match('/\b(start|started|starting|begin|began)\b/u', $lower)) {
            return self::CANONICAL_IN_PROGRESS;
        }

        return null;
    }

    public static function canonicalFromParserToken(?string $parserStatus): ?string
    {
        if ($parserStatus === null) {
            return null;
        }

        $t = mb_strtolower(trim($parserStatus));
        if ($t === '') {
            return null;
        }

        if (in_array($t, ['printing', 'printed'], true)) {
            return self::CANONICAL_PRINTING;
        }
        if (in_array($t, ['designing', 'design'], true)) {
            return self::CANONICAL_DESIGNING;
        }
        if (in_array($t, ['close', 'closed', 'closing'], true)) {
            return self::CANONICAL_CLOSED;
        }
        if (in_array($t, ['start', 'started', 'begin'], true)) {
            return self::CANONICAL_IN_PROGRESS;
        }
        $sys = self::mapParserTokenToSystemStatus($parserStatus);
        if ($sys === 'Completed') {
            return self::CANONICAL_COMPLETED;
        }
        if ($sys === 'Delivered') {
            return self::CANONICAL_CLOSED;
        }
        if ($sys === 'In Progress') {
            return self::CANONICAL_IN_PROGRESS;
        }

        return null;
    }

    public static function canonicalFallbackFromSystem(?string $system): ?string
    {
        if ($system === null || $system === '') {
            return null;
        }

        return match ($system) {
            'Completed' => self::CANONICAL_COMPLETED,
            'Delivered' => self::CANONICAL_CLOSED,
            'In Progress' => self::CANONICAL_IN_PROGRESS,
            default => null,
        };
    }

    private static function messageLooksNegatedForStatus(string $lower): bool
    {
        if (preg_match('/\b(?:don\'t|do not|dont)\s+(?:complete|finish|close|start|print|design)/u', $lower)) {
            return true;
        }
        if (preg_match('/\bnot\s+(?:complete|completed|finish|finished|done|closed|started)\b/u', $lower)) {
            return true;
        }
        if (preg_match('/\bno\s+(?:complete|completion|finish|close|start)\b/u', $lower)) {
            return true;
        }

        return false;
    }
}

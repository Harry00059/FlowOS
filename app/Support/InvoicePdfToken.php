<?php

declare(strict_types=1);

namespace App\Support;

/**
 * HMAC token for public invoice PDF links (replaces legacy pdf_share_verify for invoice scope).
 */
final class InvoicePdfToken
{
    private const PURPOSE = 'invoice_pdf';

    public static function verify(string $token, int $invoiceId): bool
    {
        if ($token === '' || $invoiceId <= 0) {
            return false;
        }

        if (hash_equals(self::sign($invoiceId), $token)) {
            return true;
        }

        if (function_exists('pdf_share_verify')) {
            $v = pdf_share_verify($token, 'invoice');

            return is_array($v) && (int) ($v['id'] ?? 0) === $invoiceId;
        }

        return false;
    }

    /**
     * Build a share token for an invoice (use in emails / “copy link”).
     */
    public static function make(int $invoiceId): string
    {
        return self::sign($invoiceId);
    }

    private static function sign(int $invoiceId): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            $key = $decoded !== false ? $decoded : $key;
        }

        return hash_hmac('sha256', self::PURPOSE.':'.$invoiceId, $key);
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

/**
 * HMAC token for public CCTV quotation share links (legacy pdf_share scope "cctv").
 */
final class CctvQuotationPdfToken
{
    private const PURPOSE = 'cctv_quotation_share';

    public static function verify(string $token, int $quotationId): bool
    {
        if ($token === '' || $quotationId <= 0) {
            return false;
        }

        if (hash_equals(self::sign($quotationId), $token)) {
            return true;
        }

        if (function_exists('pdf_share_verify')) {
            $v = pdf_share_verify($token, 'cctv');

            return is_array($v) && (int) ($v['id'] ?? 0) === $quotationId;
        }

        return false;
    }

    public static function make(int $quotationId): string
    {
        return self::sign($quotationId);
    }

    public static function shareUrl(int $quotationId): string
    {
        return route('cctv-quotations.public', ['quotation' => $quotationId, 't' => self::make($quotationId)]);
    }

    private static function sign(int $quotationId): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            $key = $decoded !== false ? $decoded : $key;
        }

        return hash_hmac('sha256', self::PURPOSE.':'.$quotationId, $key);
    }
}

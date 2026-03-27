<?php

/**
 * PDF Share — Token generation and verification for shareable invoice/quotation links
 * Used for "Send PDF via WhatsApp" across all sections.
 *
 * Laravel routes: invoice PDF and CCTV quotation share verify both this legacy format and
 * App\Support\InvoicePdfToken / CctvQuotationPdfToken (APP_KEY) tokens.
 */
if (! function_exists('pdf_share_secret')) {
    function pdf_share_secret(): string
    {
        $s = (string) config('flow.pdf_share_secret', '');
        if ($s !== '') {
            return $s;
        }
        $cred = (string) config('credentials.encryption_key', '');
        if ($cred !== '') {
            return $cred;
        }

        return 'sst_ventures_pdf_share_key';
    }
}

if (! function_exists('pdf_share_token')) {
    /**
     * Generate a share token for invoice/quotation (valid ~7 calendar days via day-bucket HMAC).
     */
    function pdf_share_token(int $id, string $type = 'invoice'): string
    {
        $secret = pdf_share_secret();
        $day = (int) floor(time() / 86400);
        $payload = $type.'|'.$id.'|'.$day;
        $sig = hash_hmac('sha256', $payload, $secret);

        return base64_encode($id.':'.$sig);
    }
}

if (! function_exists('pdf_share_verify')) {
    /**
     * Verify token and return type + id, or false.
     *
     * @return array{type: string, id: int}|false
     */
    function pdf_share_verify(string $token, string $expected_type = 'invoice'): array|false
    {
        if ($token === '') {
            return false;
        }
        $dec = base64_decode($token, true);
        if ($dec === false || ! str_contains($dec, ':')) {
            return false;
        }
        [$idRaw, $sig] = explode(':', $dec, 2);
        $id = (int) $idRaw;
        if ($id <= 0) {
            return false;
        }
        $secret = pdf_share_secret();
        for ($d = 0; $d <= 7; $d++) {
            $day = (int) floor(time() / 86400) - $d;
            $payload = $expected_type.'|'.$id.'|'.$day;
            if (hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) {
                return ['type' => $expected_type, 'id' => $id];
            }
        }

        return false;
    }
}

if (! function_exists('pdf_share_url_invoice')) {
    /**
     * Build share URL for invoice (Laravel public PDF route).
     */
    function pdf_share_url_invoice(int $id): string
    {
        $token = pdf_share_token($id, 'invoice');

        return route('invoices.pdf', ['invoice' => $id, 't' => $token]);
    }
}

if (! function_exists('pdf_share_url_invoice_view')) {
    /**
     * Public HTML invoice page (token-verified, no login). Uses same day-bucket token as PDF links.
     */
    function pdf_share_url_invoice_view(int $id): string
    {
        $token = pdf_share_token($id, 'invoice');

        return route('invoices.public-share', ['invoice' => $id, 't' => $token]);
    }
}

if (! function_exists('pdf_share_url_quotation')) {
    /**
     * Legacy-style quotation share path (no FlowOS route yet). Point APP_URL at the app root.
     */
    function pdf_share_url_quotation(int $id): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $token = pdf_share_token($id, 'quotation');

        return $base.'/quotations/share.php?id='.$id.'&t='.urlencode($token);
    }
}

if (! function_exists('pdf_share_url_cctv')) {
    /**
     * Build share URL for CCTV quotation (Laravel public share page).
     */
    function pdf_share_url_cctv(int $id): string
    {
        $token = pdf_share_token($id, 'cctv');

        return route('cctv-quotations.public', ['quotation' => $id, 't' => $token]);
    }
}

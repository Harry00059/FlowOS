<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Encrypts job-level / customer credential vault values (AES-256-CBC).
 * Decrypt supports CBC (iv + ciphertext) and legacy GCM (iv + tag + ciphertext).
 */
final class CredentialEncryption
{
    /**
     * Encrypt plaintext for storage.
     *
     * @return string Base64-encoded (iv + ciphertext), or empty on failure / empty input
     */
    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $keyMaterial = (string) config('credentials.encryption_key', '');
        if ($keyMaterial === '') {
            Log::warning('[SST Credentials] CREDENTIAL_ENCRYPTION_KEY is not set — encryption aborted.');

            return '';
        }
        $key = hash('sha256', $keyMaterial, true);
        $iv = random_bytes(16);
        $enc = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($enc === false) {
            return '';
        }

        return base64_encode($iv.$enc);
    }

    /**
     * Decrypt stored value.
     * Supports: (1) AES-256-CBC [iv(16)+enc], (2) legacy AES-256-GCM [iv(16)+tag(16)+enc].
     */
    public static function decrypt(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }
        $keyMaterial = (string) config('credentials.encryption_key', '');
        if ($keyMaterial === '') {
            Log::warning('[SST Credentials] CREDENTIAL_ENCRYPTION_KEY is not set — decryption aborted.');

            return '';
        }
        $key = hash('sha256', $keyMaterial, true);
        $raw = base64_decode($encrypted, true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $enc = substr($raw, 16);
        $dec = openssl_decrypt($enc, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($dec !== false) {
            return $dec;
        }
        if (strlen($raw) >= 33 && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $tag = substr($raw, 16, 16);
            $enc = substr($raw, 32);
            $dec = openssl_decrypt($enc, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

            return $dec !== false ? $dec : '';
        }

        return '';
    }
}

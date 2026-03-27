<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Job / customer credential vault (AES-256-CBC)
    |--------------------------------------------------------------------------
    |
    | 32-byte secret; base64 or hex is fine (it is hashed with SHA-256 for the key).
    | Generate: openssl rand -base64 32
    |
    */

    'encryption_key' => env('CREDENTIAL_ENCRYPTION_KEY', ''),

];

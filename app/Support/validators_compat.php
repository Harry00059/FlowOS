<?php

use App\Support\SstValidators;

if (! function_exists('validateMobile')) {
    /**
     * @return string 10 digits or empty
     */
    function validateMobile($value): string
    {
        return SstValidators::mobile($value);
    }
}

if (! function_exists('validateEmail')) {
    /**
     * @return string trimmed email or empty
     */
    function validateEmail($value): string
    {
        return SstValidators::email($value);
    }
}

if (! function_exists('validateDate')) {
    function validateDate($value, string $format = 'Y-m-d'): string|false
    {
        return SstValidators::date($value, $format);
    }
}

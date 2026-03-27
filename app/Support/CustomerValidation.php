<?php

namespace App\Support;

/**
 * Accessors for customer validation enums and limits (config/customers.php).
 */
final class CustomerValidation
{
    /** @return list<string> */
    public static function siteTypes(): array
    {
        return config('customers.site_types', []);
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return config('customers.statuses', []);
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return config('customers.roles', []);
    }

    public static function maxName(): int
    {
        return (int) config('customers.max.name', 100);
    }

    public static function maxArea(): int
    {
        return (int) config('customers.max.area', 100);
    }

    public static function maxEmail(): int
    {
        return (int) config('customers.max.email', 100);
    }

    public static function maxAddress(): int
    {
        return (int) config('customers.max.address', 2000);
    }
}

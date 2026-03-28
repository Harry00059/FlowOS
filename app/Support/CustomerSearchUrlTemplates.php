<?php

declare(strict_types=1);

namespace App\Support;

/**
 * URL patterns with a literal __ID__ placeholder for Alpine customer search combobox.
 */
final class CustomerSearchUrlTemplates
{
    private const STUB_ID = 999_999_999;

    public static function crmCustomerShowTemplate(): string
    {
        $stub = self::STUB_ID;

        return str_replace((string) $stub, '__ID__', route('crm.customers.show', ['customer' => $stub]));
    }

    public static function employeeCustomerEditTemplate(): string
    {
        $stub = self::STUB_ID;

        return str_replace((string) $stub, '__ID__', route('employee.customers.edit', ['customer' => $stub]));
    }
}

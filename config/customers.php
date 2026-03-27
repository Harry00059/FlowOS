<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Customer enums (legacy config/validators.php)
    |--------------------------------------------------------------------------
    */

    'site_types' => ['home', 'shop', 'office', 'multi_floor', 'other'],

    'statuses' => ['active', 'inactive', 'deleted'],

    'roles' => ['admin', 'employee', 'accountant', 'hr'],

    /*
    |--------------------------------------------------------------------------
    | Max lengths (align with DB columns where applicable)
    |--------------------------------------------------------------------------
    */

    'max' => [
        'name' => 100,
        'area' => 100,
        'email' => 100,
        'address' => 2000,
    ],

];

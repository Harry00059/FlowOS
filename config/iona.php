<?php

declare(strict_types=1);

return [

    'default_profit_percent' => (float) env('IONA_DEFAULT_PROFIT_PERCENT', 20.0),

    'low_margin_threshold_pct' => (float) env('IONA_LOW_MARGIN_THRESHOLD_PCT', 8.0),

    'currency_symbol' => env('IONA_CURRENCY_SYMBOL', '₹'),

];

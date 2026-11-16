<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mercado Pago commission
    |--------------------------------------------------------------------------
    |
    | Mercado Pago charges its commission on the GROSS amount charged to the
    | customer, not on the base price. Since the customer pays the commission,
    | the gross amount must be derived by division, not by addition:
    |
    |   rate  = fee_percent * (1 + iva_percent)
    |   gross = base / (1 - rate)
    |
    | Adding the fee on top of the base always loses money.
    |
    */

    'mp_fee_percent' => (float) env('MP_FEE_PERCENT', 3.49),

    'mp_fee_iva_percent' => (float) env('MP_FEE_IVA_PERCENT', 21.0),

    /*
    |--------------------------------------------------------------------------
    | Collection rules
    |--------------------------------------------------------------------------
    */

    // Day of the month the monthly quota is due.
    'due_day' => (int) env('PAYMENT_DUE_DAY', 10),

    // Days after the due date before an unpaid quota counts as overdue.
    'grace_days' => (int) env('PAYMENT_GRACE_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Auto-suspend
    |--------------------------------------------------------------------------
    |
    | Automatically suspend clients with overdue payments beyond the configured
    | number of days. Disabled by default — enable explicitly when ready.
    |
    */

    // Auto-suspend clients with overdue payments beyond this many days.
    // Set to false to disable auto-suspend entirely.
    'auto_suspend_days' => (int) env('PAYMENT_AUTO_SUSPEND_DAYS', 30),

    // Enable/disable automatic suspension (default: disabled)
    'auto_suspend_enabled' => (bool) env('PAYMENT_AUTO_SUSPEND_ENABLED', false),
];

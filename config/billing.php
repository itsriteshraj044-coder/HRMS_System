<?php

return [
    // Days after issue before an invoice is due.
    'due_days' => (int) env('BILLING_DUE_DAYS', 7),

    'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'INV'),
    'receipt_prefix' => env('BILLING_RECEIPT_PREFIX', 'RCT'),

    // What an expired / cancelled workspace may still do (data is never deleted):
    //   read_only — everything stays visible, changes are blocked
    //   billing_only — only billing, account and sign-out pages work
    'expired_access' => env('BILLING_EXPIRED_ACCESS', 'read_only'),

    // Renewal reminder offsets (days before the period / trial ends).
    'reminder_days' => [7, 3, 1],

    // Seller details printed on invoices.
    'seller' => [
        'name' => env('BILLING_SELLER_NAME', env('APP_NAME', 'HRMS')),
        'address' => env('BILLING_SELLER_ADDRESS'),
        'tax_id' => env('BILLING_SELLER_TAX_ID'),
        'email' => env('BILLING_SELLER_EMAIL'),
    ],

    // Optional online gateways. Each is off until its credentials are set.
    'gateways' => [
        'razorpay' => [
            'enabled' => (bool) env('RAZORPAY_ENABLED', false),
            'key_id' => env('RAZORPAY_KEY_ID'),
            'key_secret' => env('RAZORPAY_KEY_SECRET'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        ],
        'stripe' => [
            'enabled' => (bool) env('STRIPE_ENABLED', false),
            'secret_key' => env('STRIPE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'tolerance' => 300,
        ],
        'paypal' => [
            'enabled' => (bool) env('PAYPAL_ENABLED', false),
            'mode' => env('PAYPAL_MODE', 'sandbox'),
            'client_id' => env('PAYPAL_CLIENT_ID'),
            'client_secret' => env('PAYPAL_CLIENT_SECRET'),
            'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        ],
    ],
];

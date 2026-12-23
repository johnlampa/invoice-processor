<?php

return [

    'company' => env('COMPANY_NAME', 'Harbor Supply Co.'),

    'api_token' => env('API_TOKEN'),

    // Cents. Clean invoices above this still need a person.
    'auto_approval_limit' => (int) env('AUTO_APPROVAL_LIMIT', 500000),

    // A unit price may exceed the PO by this share before it is questioned.
    'price_tolerance' => 0.01,

    // Same vendor and total within this many days looks like a re-issued invoice.
    'duplicate_window_days' => 45,

    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', false),
        'provider' => env('AI_PROVIDER', 'openai-compatible'),
        'model' => env('AI_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 60),
        'max_pages' => 5,

        // USD per million tokens, used for cost reporting only.
        'input_price' => (float) env('AI_INPUT_PRICE', 0),
        'output_price' => (float) env('AI_OUTPUT_PRICE', 0),
    ],

];

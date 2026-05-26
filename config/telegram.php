<?php

return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', 'lab2-petruchik-secret'),
    'admin_ids' => array_filter(array_map('trim', explode(',', env('TELEGRAM_ADMIN_IDS', '')))),
    'payment_provider_token' => env('TELEGRAM_PAYMENT_PROVIDER_TOKEN', ''),
    'payment_currency' => env('TELEGRAM_PAYMENT_CURRENCY', 'XTR'),
    'admin_email' => env('SHOP_ADMIN_EMAIL', 'admin@example.com'),
];
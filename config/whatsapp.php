<?php

return [
    /*
     * Base URL n8n WA Gateway (webhook-test saat development, /webhook saat production).
     */
    'base' => env('WA_GATEWAY_BASE', 'https://agent.sidbm.net/webhook-test'),

    /*
     * Format user:pass. Dikirim sebagai Authorization: Basic base64(user:pass).
     */
    'api_key' => env('WA_GATEWAY_API_KEY'),
];

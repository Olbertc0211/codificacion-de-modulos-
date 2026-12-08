<?php

return [
    "mercadopago" => [
        "access_token" => env("MERCADOPAGO_ACCESS_TOKEN"),
        "sandbox" => (bool) env("MERCADOPAGO_SANDBOX", true),
        "demo_payments" => (bool) env("SUPLEMENTOR_DEMO_PAYMENTS", false),
        "frontend_url" => env("FRONTEND_URL", "http://localhost/suplementor/index.html"),
    ],
];

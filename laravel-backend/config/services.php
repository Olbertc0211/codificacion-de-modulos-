<?php

return [
    "mercadopago" => [
        "access_token" => env("MERCADOPAGO_ACCESS_TOKEN"),
        "sandbox" => (bool) env("MERCADOPAGO_SANDBOX", true),
        "frontend_url" => env("FRONTEND_URL", "http://localhost/suplementor/index.html"),
    ],
];

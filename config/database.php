<?php

declare(strict_types=1);
return [
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_NAME'),
    'schema' => env('DB_SCHEMA', 'teh_sari'),
    'user' => env('DB_USER'),
    'password' => env('DB_PASSWORD'),
];

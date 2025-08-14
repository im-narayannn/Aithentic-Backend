<?php

return [
    'service' => [
        'name' => env('OTEL_SERVICE_NAME', 'user-service'),
        'version' => env('OTEL_SERVICE_VERSION', '1.0.0'),
    ],
    'exporter' => [
        'endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://localhost:4318'),
        'exporter' => env('OTEL_TRACES_EXPORTER', 'otlp'),
        'enabled' => env('OTEL_PHP_AUTOLOAD_ENABLED', false),
    ],
];

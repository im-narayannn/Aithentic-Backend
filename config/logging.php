<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that gets used when writing
    | messages to the logs. The name specified in this option should match
    | one of the channels defined in the "channels" configuration array.
    |
    */

    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Out of
    | the box, Laravel uses the Monolog PHP logging library. This gives
    | you a variety of powerful log handlers / formatters to utilize.
    |
    | Available Drivers: "single", "daily", "slack", "syslog",
    |                    "errorlog", "monolog",
    |                    "custom", "stack"
    |
    */

    'channels' => [
        'stack' => [
            'driver' => 'stack',
            'channels' => ['single'],
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path(LARAVEL_LOG_FILE_PATH),
            'level' => 'debug',
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path(LARAVEL_LOG_FILE_PATH),
            'level' => 'debug',
            'days' => 14,
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => 'Laravel Log',
            'emoji' => ':boom:',
            'level' => 'critical',
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => 'debug',
            'handler' => SyslogUdpHandler::class,
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
            ],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => 'debug',
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => 'debug',
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path(LARAVEL_LOG_FILE_PATH),
        ],

        'queue_custom_channel' => [
            'driver' => 'single',
            'path' => storage_path('logs/queue.log')
        ],

        'stripe' => [
            'driver' => 'single',
            'path' => storage_path('logs/stripe.log')
        ],

        'database_error' => [
            'driver' => 'single',
            'path' => storage_path('logs/database.log')
        ],

        'bulk-upload-tech' => [
            'driver' => 'daily',
            'path' => storage_path('logs/bulk-upload-tech.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'bulk-asset-creation-job' => [
            'driver' => 'daily',
            'path' => storage_path('logs/bulk-asset-creation-job.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'process-item-tech-job' => [
            'driver' => 'daily',
            'path' => storage_path('logs/process-item-tech-job.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'export-files-job' => [
            'driver' => 'daily',
            'path' => storage_path('logs/export-files-job.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'asset-upload-stats' => [
            'driver' => 'daily',
            'path' => storage_path('logs/asset-upload-stats.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'aad_logs_channel' => [
            'driver' => 'single',
            'path' => storage_path('logs/aad.log'),
            'level' => 'debug'
        ],

        'app_logs' => [
            'driver' => 'daily',
            'path' => storage_path(LARAVEL_LOG_FILE_PATH),
            'level' => 'debug',
            'days' => 30
        ],

        'auto-create-software' => [
            'driver' => 'daily',
            'path' => storage_path('logs/auto-create-software.log'),
            'level' => 'debug',
            'days' => 14
        ],

        'sent-email-logs' => [
            'driver' => 'daily',
            'path' => storage_path('logs/send-email-logs.log'),
            'level' => 'debug',
            'days' => 14
        ],

        'failed-email-logs' => [
            'driver' => 'daily',
            'path' => storage_path('logs/failed-email-logs.log'),
            'level' => 'debug',
            'days' => 14
        ],

        'suggested-matches' => [
            'driver' => 'daily',
            'path' => storage_path('logs/suggested-matches.log'),
            'level' => 'debug',
            'days' => 14
        ],

        'aidentify-webhook' => [
            'driver' => 'daily',
            'path' => storage_path('logs/aidentify-webhook.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],

        'bulk-file-upload' => [
            'driver' => 'daily',
            'path' => storage_path('logs/bulk-file-upload.log'),
            'level' => 'debug',
            'days' => 14,
            'permission' => 0777
        ],
    ],

];

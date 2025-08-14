<?php

use Illuminate\Support\Str;

/**
 * @SuppressWarnings("php:S2007")
 */
$supervisorConfig = [
    'connection' => 'redis',
    'queue' => [
        env('REDIS_QUEUE', 'default'),
        'files',
        'auto-match-softwares',
        'auto-unlink-softwares',
        'auto-create-softwares'
    ],
    'balance' => 'auto',
    'processes' => 25,
    'tries' => 4,
    'timeout' => 7200
];

/**
 * @SuppressWarnings("php:S2007")
 */
$supervisorLimitedConfig = [
    'connection' => 'redis',
    'queue' => [
        'process-item-tech',
        'cache-components',
        'p1',
        'p2',
        'p3',
        'p4'
    ],
    'processes' => 1,
    'tries' => 4,
    'timeout' => 7200
];

return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => 'horizon',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_') . '_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:' . env('REDIS_QUEUE', 'default') => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 1,
        'recent_failed' => 3600,
        'failed' => 3600,
        'monitored' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon worker
    | may consume before it is terminated and restarted. You should set
    | this value according to the resources available to your server.
    |
    */

    'memory_limit' => 1024,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'environments' => [
        'local' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
        'dev' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
        'qa' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
        'uat' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
        'preprod' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
        'production' => [
            'supervisor-1' => $supervisorConfig,
            'supervisor-limited' => $supervisorLimitedConfig,
        ],
    ],
];

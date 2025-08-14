<?php

use Dotenv\Dotenv;
use Aws\SecretsManager\SecretsManagerClient;

/*
|--------------------------------------------------------------------------
| Create The Application
|--------------------------------------------------------------------------
|
| The first thing we will do is create a new Laravel application instance
| which serves as the "glue" for all the components of Laravel, and is
| the IoC container for the system binding all of the various parts.
|
*/
$app = new Illuminate\Foundation\Application(
    $_ENV['APP_BASE_PATH'] ?? dirname(__DIR__)
);

$envFile = '.env.' . env('APP_ENV');

// Load environment variables from .env file
if ($envFile === '.env.') {
    $envFile = '.env';
}

if (file_exists($app->basePath($envFile))) {
    Dotenv::createImmutable($app->basePath(), $envFile, false)->safeLoad();

    // Load secrets from AWS Secrets Manager
    $client = new SecretsManagerClient([
        'credentials' => [
            'key' => env('AWS_EVENT_MANAGER_KEY'),
            'secret' => env('AWS_EVENT_MANAGER_SECRET')
        ],
        'version' => env('AWS_EVENT_MANAGER_VERSION'),
        'region' => env('AWS_EVENT_MANAGER_REGION')
    ]);
    // Get the secret values
    $result = $client->getSecretValue([
        'SecretId' => env('AWS_SECRET_MANAGER_NAME'),
    ]);
    
    // Parse the secret values and set them as environment variables
    if (isset($result['SecretString'])) {
        $secrets = json_decode($result['SecretString'], true);
        foreach ($secrets as $key => $value) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}


/*
|--------------------------------------------------------------------------
| Bind Important Interfaces
|--------------------------------------------------------------------------
|
| Next, we need to bind some important Interfaces into the container so
| we will be able to resolve them when needed. The kernels serve the
| incoming requests to this application from both the web and CLI.
|
*/
$app->singleton(
    Illuminate\Contracts\Http\Kernel::class,
    App\Http\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Console\Kernel::class,
    App\Console\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Debug\ExceptionHandler::class,
    App\Exceptions\Handler::class
);

/*
|--------------------------------------------------------------------------
| Return The Application
|--------------------------------------------------------------------------
|
| This script returns the application instance. The instance is given to
| the calling script so we can separate the building of the instances
| from the actual running of the application and sending responses.
|
*/
return $app;

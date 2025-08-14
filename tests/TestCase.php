<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Contracts\Console\Kernel;

abstract class TestCase extends BaseTestCase
{
    private const IN_MEMORY_DB = ':memory:';
    public function createApplication()
    {
        $app = require __DIR__ . '/../bootstrap/app.php'; //NOSONAR
    
        // Set environment variables before app boots
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        putenv('DB_DATABASE=' . self::IN_MEMORY_DB);
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = self::IN_MEMORY_DB;
        $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_DATABASE'] = self::IN_MEMORY_DB;
    
        // Boot the application
        $app->make(Kernel::class)->bootstrap();
    
        // Manually override Laravel's config
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', self::IN_MEMORY_DB);
    
        return $app;
    }
}

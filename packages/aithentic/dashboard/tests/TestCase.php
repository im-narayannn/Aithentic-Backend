<?php

namespace Aithentic\Dashboard\Tests;

use Aithentic\Dashboard\DashboardServiceProvider;

class TestCase extends \Orchestra\Testbench\TestCase
{
    /**
     * Get package providers.
     *
     * @param  \Illuminate\Foundation\Application  $app
     *
     * @return array
     */
    protected function getPackageProviders($app)
    {
        return [
            DashboardServiceProvider::class,
        ];
    }
}

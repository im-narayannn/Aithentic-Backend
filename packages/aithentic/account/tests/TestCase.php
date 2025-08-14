<?php

namespace Aithentic\Account\Tests;

use Aithentic\Account\AccountServiceProvider;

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
            AccountServiceProvider::class,
        ];
    }
}

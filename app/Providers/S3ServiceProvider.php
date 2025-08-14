<?php

/**
 * Service Provider for AWS S3 Client Integration
 *
 * This file is part of the Laravel application and is responsible for registering
 * and configuring the AWS S3 Client used throughout the application.
 *
 * @package    App\Providers
 * @author     Lalit kumar <lalit@aithentic.com>
 * @copyright  Copyright (c) 2025 Your Company
 * @license    https://opensource.org/licenses/MIT MIT License
 */

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Aws\S3\S3Client;

class S3ServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(S3Client::class, function () {
            return new S3Client([
                'version' => 'latest',
                'region' => config('filesystems.disks.s3-private.region'),
                'credentials' => [
                    'key' => config('filesystems.disks.s3-private.key'),
                    'secret' => config('filesystems.disks.s3-private.secret'),
                ],
                'debug' => false
            ]);
        });
    }
}



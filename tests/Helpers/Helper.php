<?php

use Illuminate\Support\Facades\Auth;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;

if (!function_exists('mockAuthUser')) {
    /**
     * Function to mock authenticated user
     * @param User|null $user
     */
    /**
     * @SuppressWarnings("php:S2007")
     */
    function mockAuthUser($user = null)
    {
        Auth::shouldReceive('user')->andReturn($user);
    }
}

if (!function_exists('getUserAndAdminUser')) {
    /**
     * Function to get an admin user and a specific user.
     * @param int $clientId
     * @return array
     */
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getUserAndAdminUser()
    {
        // Fetch admin user (UserId = 1)
        $adminUser = User::where('UserId', 1)->first();
    
        // Fetch a random user, excluding UserId = 11395 and also excluding admin (UserId = 1)
        $user = User::where('UserId', '!=', 11395)
            ->where('UserId', '!=', 1)
            ->inRandomOrder()
            ->first();
    
        return [
            'adminUser' => $adminUser,
            'user' => $user
        ];
    }
    
}

if (!function_exists('getAdminClientId')) {
    /**
     * Function to get the client ID for an admin user
     * @param int $userId
     * @return int|null
     */
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getAdminClientId($userId)
    {
        return DB::table('UserClientLink')
            ->where('UserId', $userId)
            ->value('ClientId');
    }
}

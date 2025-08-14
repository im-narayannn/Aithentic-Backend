<?php

namespace App\Repository\User;

use App\Services\Traits\v8\ProjectConstantTrait;
use Illuminate\Database\QueryException;
use App\Models\User\UserClientLink;
use App\Exceptions\CustomException;
use App\Models\User\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpFoundation\Response;

class UserRepository
{

    // Use project constants trait to access predefined constants.
    use ProjectConstantTrait;

    public function __construct()
    {
        $this->initializeConstants();
    }

    public function getActiveUserEmails($clientId)
    {
        try {
            return UserClientLink::query()
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->where('UserClientLink.ClientId', $clientId)
                ->where('u.UserStatus', ACTIVE)
                ->select('u.Email')
                ->pluck('u.Email');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function getUserById($userId)
    {
        try {
            return User::findOrFail($userId);
        } catch (ModelNotFoundException $e) {
            throw new CustomException(
                'User not found',
                Response::HTTP_NOT_FOUND
            );
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}

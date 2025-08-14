<?php

namespace App\Services\Traits\v8;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use App\Models\User\User;

trait AuthTrait
{
    /**
     * Cached authenticated user instance.
     *
     * @var Authenticatable|null
     */
    private ?Authenticatable $authenticateUser = null;

    /**
     * Cached authenticated user's ID.
     *
     * @var int|null
     */
    private ?int $authenticateUserId = null;

    /**
     * Cached authenticated user's client ID.
     *
     * @var int|null
     */
    private ?int $authenticateClientId = null;

    /**
     * Initialize authentication context.
     *
     * Should be explicitly called from the constructor of the using class,
     * since traits do not have constructors.
     *
     * @return void
     */
    protected function initializeAuth(int|null|string $userId = null): void
    {
        $user = User::where('UserId', $userId)->first() ?? null;
        $this->authenticateUser = $user ?? Auth::user();

        if ($this->authenticateUser?->userClientLink) {
            $this->authenticateUserId = $this->authenticateUser?->UserId;
            $this->authenticateClientId = $this->authenticateUser?->userClientLink?->ClientId;
        }
    }

    protected function getAuthenticatedUser(): ?Authenticatable
    {
        return $this->authenticateUser ??
            throw new CustomException('User not authenticated', Response::HTTP_UNAUTHORIZED);
    }

    protected function getUserId(): ?int
    {
        return $this->authenticateUserId ??
            throw new CustomException('User ID not found');
    }

    protected function getClientId(): ?int
    {
        return $this->authenticateClientId ??
            throw new CustomException('Client ID not found');
    }

    protected function isAuthenticated(): bool
    {
        return $this->authenticateUser !== null;
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\User\UserRole;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class CheckUserRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $response = null;

        $user = auth('api')->user();

        if (!$user) {
            Log::warning('Unauthorized access attempt to Bulk Asset Creation API', [
                'ip' => $request->ip(),
                'requested_client_id' => $request->input('ClientId')
            ]);

            $response = new JsonResponse(
                ['message' => [__('message.unauthorized')]],
                Response::HTTP_UNAUTHORIZED
            );
        } else {
            $user = $user->load('role.userRole');

            if (!$request->has('UI')) {
                $response = $next($request);
            } elseif (
                !$request->UI &&
                $user->role &&
                $user->role->userRole &&
                $user->role->userRole->UserRoleName === UserRole::SMARTCREATOR
            ) {
                $response = $next($request);
            } else {
                Log::warning('Forbidden access attempt to Bulk Asset Creation API', [
                    'user_id' => $user->id ?? 'unknown',
                    'ip' => $request->ip(),
                    'requested_client_id' => $request->input('ClientId')
                ]);

                $response = new JsonResponse(
                    ['message' => [__('message.forbidden')]],
                    Response::HTTP_FORBIDDEN
                );
            }
        }

        return $response;
    }
}

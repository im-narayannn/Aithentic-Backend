<?php

namespace App\Http\Middleware;

use App\Models\Clients\Client;
use App\Models\Transaction\Subscription;
use App\Models\User\UserRole;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Redis;

class CheckClientStatus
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
        $user = auth('api')->user();
        $roleId = $user->role->RoleId;
        $client = $user->userClientLink->userClient;
        $clientId = $client->ClientId;
        $subscriberRoles = [
            UserRole::SUPPLIERSUBSCRIBER,
            UserRole::MANUSUBSCRIBER,
            UserRole::ENDUSERSUBSCRIBER,
            UserRole::SUPPORTSUBSCRIBER,
        ];
        Log::channel('app_logs')->info('CheckClientStatus Middleware - ClientId: ' . $clientId);
        Log::channel('app_logs')->info('CheckClientStatus Middleware - ClientStatus: ' . $client->ClientStatus);
        Log::channel('app_logs')->info('CheckClientStatus Middleware - RoleId: ' . $roleId);
        if (in_array($roleId, $subscriberRoles) ||
            $clientId == UserRole::ADMIN
        ) {
            $clientStatus = $client->ClientStatus;
        } else {
            $clientStatus = Redis::get('userClientStatus:' . $user->UserId);
            if (is_null($clientStatus)) {
                Log::channel('app_logs')->info('CheckClientStatus Middleware - ClientStatus not found in Redis');
                $clientStatus = $client->ClientStatus;
                Redis::set('userClientStatus:' . $user->UserId, $clientStatus);
            }
        }

        if ($clientStatus == Client::ACTIVE) {
            $subscription = $user->userClientLink->subscription;
            $isSubscriptionInactive = is_null($subscription) || (
                $subscription && (
                    $subscription->SubscriptionStatus === Subscription::ACTIVE ||
                    !$subscription->PlanSlotId
                )
            );
            return $isSubscriptionInactive
                ? $next($request)
                : new JsonResponse(['message' => [__('message.subscription_inactive')]], Response::HTTP_FORBIDDEN);
        } else {
            return new JsonResponse(['message' => [__('message.account_suspended')]], Response::HTTP_FORBIDDEN);
        }
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyClientLink;
use App\Models\Request\SuspendRequest;
use Closure;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class AccountSuspended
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
        $res = $this->restrictContractOperations($request);
        if($res)
            return $res;
        return $next($request);
    }

    // check if account suspended by me or my partner
    // if anyone has suspended, then do not allow user to create contract or perform any operations on them.
    private function restrictContractOperations($request) {
        $userClientLink = auth('api')->user()->userClientLink;
        $subscriptionId = $userClientLink->subscription->SubscriptionId;
        $checkSuspendedMyAccount = SuspendRequest::where('SubscriptionId', $subscriptionId)
                        ->whereIn('Status', [SuspendRequest::SUSPENDED, SuspendRequest::SUSPEND_REQUESTED])
                        ->count();
        //find clientId of selected company and role
        $checkSuspendedPartnerAccount = CompanyClientLink::join('Client as c', 'c.ClientId', '=', 'CompanyClientLink.ClientId')
                                        ->join('Subscription as s', 's.ClientId', '=', 'c.ClientId')
                                        ->join('SuspendSubscriptionRequest as ssr', 'ssr.SubscriptionId', '=', 's.SubscriptionId')
                                        ->where('CompanyId', $request->CompanyIdTo)
                                        ->where('c.RoleId', $request->ClientRoleIdTo)
                                        ->whereIn('Status', [SuspendRequest::SUSPENDED, SuspendRequest::SUSPEND_REQUESTED])
                                        ->count(); 

        if($checkSuspendedMyAccount) {
            return new JsonResponse(['message' => [__('message.contract_cannot_create_suspend')]], Response::HTTP_FORBIDDEN);
        } else if($checkSuspendedPartnerAccount) {
            $roleName = ClientRole::where('ClientRoleId', $request->ClientRoleIdTo)->first()->ClientRoleName;
            return new JsonResponse(['message' => [__('message.contract_cannot_create_suspend_partner', ['user' => $roleName])]], Response::HTTP_FORBIDDEN);
        }
        return false;
    }
}

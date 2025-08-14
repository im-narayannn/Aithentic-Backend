<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Company\CompanyDomain;
use Illuminate\Support\Facades\Http;
use App\Models\User\User;

class AssignGroupToKeycloak extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'assign:group';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Assign Groups to All users';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        try {
            // Construct the URL for Keycloak token endpoint
            $tokenUrl = config('services.keycloak.base_url').'/realms/master/protocol/openid-connect/token';

            // Request an access token using client credentials
            $tokenResponse = Http::asForm()->post($tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Construct the URL for the Keycloak realm and client
            $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');

            // Construct the URL for Keycloak users
            $userUrl = $realmBaseUrl.'/users';

            $groupUrl = $realmBaseUrl . '/groups';

            $users = User::whereIn('UserStatus', [User::ACTIVE, User::INACTIVE])
                            ->where('Password', 'LIKE', '$%')
                            ->orderBy('User.UserId')->get();
            foreach ($users as $user) {
                $company = $user->userClientLink->userCompany;
                $clientId = $user->userClientLink->ClientId;
                $companyDomain = CompanyDomain::where('CompanyId', $company->CompanyId)->first();
                $groupName = preg_replace("/[^A-Za-z0-9\-]/", "", $company->CompanyName)
                        . '-' . $clientId
                        . '-' . $companyDomain->CompanyDomainName;

                // Check if the token request was successful
                if ($tokenResponse->ok()) {

                    // Get the user data after creation
                    $getUsers = Http::withToken($accessToken)->get($userUrl, [
                        'search' => $user->Email
                    ]);
                    $userData = json_decode($getUsers->body());

                    if (!empty($userData)) {
                        $userId = $userData[0]->id;

                        // Search if same group exists
                        $existingGroup = Http::withToken($accessToken)->get($groupUrl, [
                            'search' => $groupName
                        ]);

                        // Extract user data
                        $group = json_decode($existingGroup->body());

                        // Check if a user with the same email already exists
                        if (!empty($group)) {
                            $groupId = $group[0]->id;

                            Http::withToken($accessToken)->put($userUrl.'/'.$userId.'/groups/'.$groupId, [
                                "groupId" => $groupId,
                                "realm" => config('services.keycloak.realm_id'),
                                "userId" => $userId
                            ]);

                        } else {
                            $groupCreate = Http::withToken($accessToken)->post($groupUrl, [
                                'name' => $groupName
                            ]);

                            if ($groupCreate->created()) {
                                // Get the user data after creation
                                $getGroup = Http::withToken($accessToken)->get($groupUrl, [
                                    'search' => $groupName
                                ]);
                                $group = json_decode($getGroup->body());
                                $groupId = $group[0]->id;

                                Http::withToken($accessToken)->put($userUrl.'/'.$userId.'/groups/'.$groupId, [
                                    "groupId" => $groupId,
                                    "realm" => config('services.keycloak.realm_id'),
                                    "userId" => $userId
                                ]);
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Jobs\v8\SendPasswordResetMail;
use App\Models\User\User;
use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyDomain;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class MigrateToKeycloak extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'migrate:keycloak {--ClientId=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate users to Keycloak';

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
     * @SuppressWarnings("php:S134")
     *
     * @return int
     */
    public function handle() {     //NOSONAR
        try {
            $clientId = $this->option('ClientId');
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
            $clientUrl = $realmBaseUrl.'/clients';

            // Construct the URL for Keycloak users
            $userUrl = $realmBaseUrl.'/users';

            // Get the list of clients from Keycloak
            $clients = Http::withToken($accessToken)->get($clientUrl, [
                'clientId' => config('keycloak.allowed_resources')
            ]);

            // Extract client data
            $clientData = json_decode($clients->body());
            $keycloakClientId = $clientData[0]->id;

            $clientRoleUrl = $realmBaseUrl.'/clients/'.$keycloakClientId.'/roles';

            $clientRoles = ClientRole::all();

            foreach ($clientRoles as $role) {
                // Get the available roles for the client
                $existRoles = Http::withToken($accessToken)->get($clientRoleUrl, [
                    'search' => $role->ClientRoleName
                ])->body();

                $existRoles = json_decode($existRoles);

                if(count($existRoles) < 1) {
                    Http::withToken($accessToken)->post($clientRoleUrl, [
                        "name" => $role->ClientRoleName
                    ]);
                }
            }

            $usersQuery = User::join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                            ->join('Client as c', 'ucl.ClientId', '=', 'c.ClientId')
                            ->join('ClientRole as cr', 'c.RoleId', '=', 'cr.ClientRoleId')
                            ->whereIn('User.UserStatus', [User::ACTIVE, User::INACTIVE])
                            ->where('User.Password', 'LIKE', '$%')
                            ->selectRaw('User.*, ucl.ClientId, cr.ClientRoleName')
                            ->orderBy('User.UserId');

            // Conditionally apply the ClientId filter if provided
            if ($clientId) {
                $usersQuery->where('ucl.ClientId', '=', $clientId);
            }

            $users = $usersQuery->get();

            foreach ($users as $user) {
                $clientRole = $user->ClientRoleName;

                // Check if the token request was successful
                if ($tokenResponse->ok()) {
                    $company = $user->userClientLink->userCompany;
                    $clientId = $user->userClientLink->ClientId;
                    $companyDomain = CompanyDomain::where('CompanyId', $company->CompanyId)->first();
                    $groupName = preg_replace(COMPANY_NAME_REGEX, "", $company->CompanyName)
                    . '-' . $clientId
                    . '-' . $companyDomain->CompanyDomainName;
                    // Search for existing users by email
                    $existingUsers = Http::withToken($accessToken)->get($userUrl, [
                        'search' => $user->Email
                    ]);

                    // Extract user data
                    $userData = json_decode($existingUsers->body());

                    // Check if a user with the same email already exists
                    if (empty($userData)) {

                        // Create a new user in Keycloak
                        $userCreate = Http::withToken($accessToken)->post($userUrl, [
                            "enabled" => true,
                            "username" => $user->Email,
                            "emailVerified" => true,
                            "email" => $user->Email,
                            "firstName" => $user->FirstName,
                            "lastName" => $user->LastName,
                            "attributes" => [
                                "ClientId" => [
                                    $user->ClientId
                                ]
                            ]
                        ]);

                        // Check if the user was created successfully
                        if ($userCreate->created()) {
                            // Get the user data after creation
                            $getUsers = Http::withToken($accessToken)->get($userUrl, [
                                'search' => $user->Email
                            ]);
                            $userData = json_decode($getUsers->body());
                            $userId = $userData[0]->id;

                            //update keycloak user id in aithentic db
                            User::where('UserId', $user->UserId)->update(['KeycloakId' => $userId]);

                            //send password reset mail to created user
                            SendPasswordResetMail::dispatch($userId);

                            // Get the available roles for the client
                            $availableRoles = Http::withToken($accessToken)->get($clientRoleUrl, [
                                'search' => $clientRole
                            ])->body();

                            $roles = json_decode($availableRoles);

                            // Construct the URL for mapping client roles to the user
                            $clientRoleMapUrl = $userUrl.'/'.$userId.'/role-mappings/clients/'.$keycloakClientId;

                            // Map the client role to the user
                            Http::withToken($accessToken)->post($clientRoleMapUrl, [
                                [
                                    "clientRole" => true,
                                    "composite" => $roles[0]->composite,
                                    "containerId" => $keycloakClientId,
                                    "id" => $roles[0]->id,
                                    "name" => $roles[0]->name
                                ]
                            ]);

                            $groupUrl = $realmBaseUrl . '/groups';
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
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}

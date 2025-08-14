<?php

namespace App\Services\v1;

use App\Models\Company\CompanyDomain;
use Illuminate\Support\Facades\Http;
use App\Models\User\User;

class KeycloakService
{
    /**
     * Save a user in Keycloak with the given information.
     *
     * @param $req Request object containing user information.
     * @param $user User object to be saved in Keycloak.
     * @return bool Returns true if the user is successfully saved, otherwise false.
     * @throws \Exception If an error occurs during the process.
     */
    public static function saveUserInKeyCloak($req, $user)
    {
        try {
            // Get the client information from the user objectGet the client information from the user object
            $clientLink = $user->userClientLink;
            $clientId = $clientLink->ClientId;
            $clientRole = $clientLink->userClient->clientRole->ClientRoleName;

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

            // Check if the token request was successful
            if ($tokenResponse->ok()) {
                // Construct the URL for the Keycloak realm and client
                $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');
                $clientUrl = $realmBaseUrl.'/clients';

                // Get the list of clients from Keycloak
                $clients = Http::withToken($accessToken)->get($clientUrl, [
                    'clientId' => config('keycloak.allowed_resources')
                ]);

                // Extract client data
                $clientData = json_decode($clients->body());
                $keycloakClientId = $clientData[0]->id;

                // Construct the URL for Keycloak users
                $userUrl = $realmBaseUrl.'/users';

                // Search for existing users by email
                $existingUsers = Http::withToken($accessToken)->get($userUrl, [
                    'search' => $user->Email
                ]);

                // Extract user data
                $userData = json_decode($existingUsers->body());

                // Check if a user with the same email already exists
                if (!empty($userData)) {
                    $existingUserId = $userData[0]->id;

                    // Delete the existing user
                    $deleteUser = Http::withToken($accessToken)->delete($userUrl.'/'.$existingUserId);
                }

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
                            $clientId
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

                    self::assignGroupToUser($user, $accessToken, $userId);

                    //update keycloak user id in aithentic db
                    $userUpdate = User::where('Email', $user->Email)->update(['KeycloakId' => $userId]);

                    $clientRoleUrl = $realmBaseUrl.'/clients/'.$keycloakClientId.'/roles';

                    // Get the available roles for the client
                    $availableRoles = Http::withToken($accessToken)->get($clientRoleUrl, [
                        'search' => $clientRole
                    ])->body();

                    $roles = json_decode($availableRoles);

                    // Construct the URL for mapping client roles to the user
                    $clientRoleMapUrl = $userUrl.'/'.$userId.'/role-mappings/clients/'.$keycloakClientId;

                    // Map the client role to the user
                    $clientRoleMap = Http::withToken($accessToken)->post($clientRoleMapUrl, [
                        [
                            "clientRole" => true,
                            "composite" => $roles[0]->composite,
                            "containerId" => $keycloakClientId,
                            "id" => $roles[0]->id,
                            "name" => $roles[0]->name
                        ]
                    ]);

                    // Reset the user's password
                    $userPassword = Http::withToken($accessToken)->put($userUrl.'/'.$userId.'/reset-password', [
                        "type" => "password",
                        "value" => $req->Password,
                        "temporary" => false
                    ]);
                }
            }

            // Return false if everything is successful
            return false;
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }
    }

    private static function assignGroupToUser($user, $accessToken, $keycloakUserId)
    {
        $company = $user->userClientLink->userCompany;
        $clientId = $user->userClientLink->ClientId;
        $companyDomain = CompanyDomain::where('CompanyId', $company->CompanyId)->first();
        $groupName = preg_replace(COMPANY_NAME_REGEX, "", $company->CompanyName)
           . '-' . $clientId
           . '-' . $companyDomain->CompanyDomainName;
        $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');
        $groupUrl = $realmBaseUrl . '/groups';
        $userUrl = $realmBaseUrl.'/users';

        // Search if same group exists
        $existingGroup = Http::withToken($accessToken)->get($groupUrl, [
            'search' => $groupName
        ]);

        // Extract user data
        $group = json_decode($existingGroup->body());

        // Check if a user with the same email already exists
        if (!empty($group)) {
            $groupId = $group[0]->id;

            Http::withToken($accessToken)->put($userUrl.'/'.$keycloakUserId.'/groups/'.$groupId, [
                "groupId" => $groupId,
                "realm" => config('services.keycloak.realm_id'),
                "userId" => $keycloakUserId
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

                Http::withToken($accessToken)->put($userUrl.'/'.$keycloakUserId.'/groups/'.$groupId, [
                    "groupId" => $groupId,
                    "realm" => config('services.keycloak.realm_id'),
                    "userId" => $keycloakUserId
                ]);
            }
        }
    }

    public static function updateUserInKeycloak($request, $user)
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

            // Check if the token request was successful
            if ($tokenResponse->ok()) {

                // Construct the URL for the Keycloak realm and client
                $realmBaseUrl = config('services.keycloak.base_url')
                            .'/admin/realms/'.config('services.keycloak.realm_id');

                // Construct the URL for Keycloak users
                $userUrl = $realmBaseUrl.'/users';

                // Get the user data after creation
                $getUsers = Http::withToken($accessToken)->get($userUrl, [
                    'search' => $user->Email
                ]);
                $userData = json_decode($getUsers->body());
                $userId = $userData[0]->id;

                // Reset the user's password
                $userUpdated = Http::withToken($accessToken)->put($userUrl.'/'.$userId, [
                    "enabled" => true,
                    "username" => $request->Email,
                    "emailVerified" => true,
                    "email" => $request->Email,
                    "firstName" => $request->FirstName,
                    "lastName" => $request->LastName,
                ]);
            }
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }

    }

    public static function logout($request)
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

            // Check if the token request was successful
            if ($tokenResponse->ok()) {

                // Construct the URL for the Keycloak realm and client
                $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');

                // Construct the URL for Keycloak sessions
                $sessionUrl = $realmBaseUrl.'/sessions';

                // Delete the user session
                $deleteUser = Http::withToken($accessToken)->delete($sessionUrl.'/'.$request->sessionId);
            }
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }
    }

    public static function updatePassword($userId, $req)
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

            // Check if the token request was successful
            if ($tokenResponse->ok()) {
                // Construct the URL for the Keycloak realm and client
                $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');

                // Construct the URL for Keycloak users
                $userUrl = $realmBaseUrl.'/users';

                // Reset the user's password
                $userPassword = Http::withToken($accessToken)->put($userUrl.'/'.$userId.'/reset-password', [
                    "type" => "password",
                    "value" => $req->Password,
                    "temporary" => false
                ]);

                return true;
            }

            return false;
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }
    }

    public static function updateGroupInKeycloak($request, $user)
    {
        $company = $user->userClientLink->userCompany;
        $clientId = $user->userClientLink->ClientId;
        $companyDomain = CompanyDomain::where('CompanyId', $company->CompanyId)->first();
        $oldGroupName = preg_replace("/[^A-Za-z0-9\-]/", "", $company->CompanyName)
            . '-' . $clientId
            . '-' . $companyDomain->CompanyDomainName;

        $newGroupName = preg_replace("/[^A-Za-z0-9\-]/", "", $request->CompanyName)
            . '-' . $clientId
            . '-' . $companyDomain->CompanyDomainName;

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

        $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');
        $groupUrl = $realmBaseUrl . '/groups';

        // Search if same group exists
        $existingGroup = Http::withToken($accessToken)->get($groupUrl, [
            'search' => $oldGroupName
        ]);

        // Extract user data
        $group = json_decode($existingGroup->body());

        // Check if a user with the same email already exists
        if (!empty($group)) {
            $groupId = $group[0]->id;
            Http::withToken($accessToken)->put($groupUrl. '/' . $groupId, [
                'name' => $newGroupName
            ]);
        }
    }

}

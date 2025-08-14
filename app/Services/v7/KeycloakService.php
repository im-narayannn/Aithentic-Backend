<?php

namespace App\Services\v7;

use App\Models\Company\CompanyDomain;
use Illuminate\Support\Facades\Http;
use App\Models\User\User;
use App\Models\User\UserMetaData;
use Illuminate\Support\Facades\Log;

/**
* @SuppressWarnings("php:S134","php:S112")
*/
class KeycloakService {

    /**
	 * @var string
	 */
	protected static $tokenUrl;

    /**
	 * @var string
	 */
	protected static $realmBaseUrl;

    /**
	 * @var string
	 */
	protected static $userUrl;

    public function __construct() {
        self::$tokenUrl = config('services.keycloak.base_url').'/realms/master/protocol/openid-connect/token';
        self::$realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');
        self::$userUrl = self::$realmBaseUrl.'/users';
    }

    /**
     * Save a user in Keycloak with the given information.
     *
     * @param $req Request object containing user information.
     * @param $user User object to be saved in Keycloak.
     * @return bool Returns true if the user is successfully saved, otherwise false.
     * @throws \Exception If an error occurs during the process.
     */
    public static function saveUserInKeyCloak($req, $user) {
        try {
            // Get the client information from the user objectGet the client information from the user object
            $clientLink = $user->userClientLink;
            $clientId = $clientLink->ClientId;
            $clientRole = $clientLink->userClient->clientRole->ClientRoleName;

            // Request an access token using client credentials
            Log::info('Keycloak credentials', [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'tokenUrl' => self::$tokenUrl,
                'baseUrl' => config('services.keycloak.base_url'),
                'realmBaseUrl'=> config('services.keycloak.base_url'),
                'realmId' => config('services.keycloak.realm_id')
            ]);

            $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);
            Log::info(['tokenResponse' => $tokenResponse]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Check if the token request was successful
            if ($tokenResponse->ok()) {
                // Construct the URL for the Keycloak realm and client
                $clientUrl = self::$realmBaseUrl.'/clients';

                // Get the list of clients from Keycloak
                $clients = Http::withToken($accessToken)->get($clientUrl, [
                    'clientId' => config('keycloak.allowed_resources')
                ]);

                // Extract client data
                $clientData = json_decode($clients->body());
                $keycloakClientId = $clientData[0]->id;

                // Search for existing users by email
                $existingUsers = Http::withToken($accessToken)->get(self::$userUrl, [
                    'search' => $user->Email
                ]);

                // Extract user data
                $userData = json_decode($existingUsers->body());

                // Check if a user with the same email already exists
                if (!empty($userData)) {
                    $existingUserId = $userData[0]->id;

                    // Delete the existing user
                    Http::withToken($accessToken)->delete(self::$userUrl.'/'.$existingUserId);
                }

                // Create a new user in Keycloak
                $userCreate = Http::withToken($accessToken)->post(self::$userUrl, [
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
                    $getUsers = Http::withToken($accessToken)->get(self::$userUrl, [
                        'search' => $user->Email
                    ]);
                    $userData = json_decode($getUsers->body());
                    $userId = $userData[0]->id;

                    self::assignGroupToUser($user, $accessToken, $userId);

                    //update keycloak user id in aithentic db
                    User::where('Email', $user->Email)->update(['KeycloakId' => $userId]);

                    $clientRoleUrl = self::$realmBaseUrl.'/clients/'.$keycloakClientId.'/roles';

                    // Get the available roles for the client
                    $availableRoles = Http::withToken($accessToken)->get($clientRoleUrl, [
                        'search' => $clientRole
                    ])->body();

                    $roles = json_decode($availableRoles);

                    // Construct the URL for mapping client roles to the user
                    $clientRoleMapUrl = self::$userUrl.'/'.$userId.'/role-mappings/clients/'.$keycloakClientId;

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

                    // Reset the user's password
                    Http::withToken($accessToken)->put(self::$userUrl.'/'.$userId.'/reset-password', [
                        "type" => "password",
                        "value" => $req->Password,
                        "temporary" => false
                    ]);

                    //enable mfa
                    if ($req->has('EnableMFA') && $req->EnableMFA) {
                        UserMetaData::where('UserId', $user->UserId)->update(['EnableMFA' => User::MFA_ENABLED]);
                        Http::withToken($accessToken)->put(self::$userUrl .'/' . $userId, [
                            "requiredActions" => [
                                "CONFIGURE_TOTP"
                            ]
                        ]);
                    }
                }
            }

            // Return false if everything is successful
            return false;
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }
    }

    private static function assignGroupToUser($user, $accessToken, $keycloakUserId) {
        $company = $user->userClientLink->userCompany;
        $clientId = $user->userClientLink->ClientId;
        $companyDomain = CompanyDomain::where('CompanyId', $company->CompanyId)->first();
        $groupName = preg_replace(COMPANY_NAME_REGEX, "", $company->CompanyName)
           . '-' . $clientId
           . '-' . $companyDomain->CompanyDomainName;

        $groupUrl = self::$realmBaseUrl . '/groups';

        // Search if same group exists
        $existingGroup = Http::withToken($accessToken)->get($groupUrl, [
            'search' => $groupName
        ]);

        // Extract user data
        $group = json_decode($existingGroup->body());

        // Check if a user with the same email already exists
        if (!empty($group)) {
            $groupId = $group[0]->id;

            Http::withToken($accessToken)->put(self::$userUrl.'/'.$keycloakUserId.'/groups/'.$groupId, [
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

                Http::withToken($accessToken)->put(self::$userUrl.'/'.$keycloakUserId.'/groups/'.$groupId, [
                    "groupId" => $groupId,
                    "realm" => config('services.keycloak.realm_id'),
                    "userId" => $keycloakUserId
                ]);
            }
        }
    }

    public function updateUserInKeycloak($request, $user) {
        try {

            // Request an access token using client credentials
            $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Check if the token request was successful
            if ($tokenResponse->ok()) {

                // Get the user data after creation
                $getUsers = Http::withToken($accessToken)->get(self::$userUrl, [
                    'search' => $user->Email
                ]);
                $userData = json_decode($getUsers->body());
                $userId = $userData[0]->id;

                // Reset the user's password
                Http::withToken($accessToken)->put(self::$userUrl.'/'.$userId, [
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

    public function updateMfaSetting($request, $user)
    {
        try {

            // Request an access token using client credentials
            $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Check if the token request was successful
            if ($tokenResponse->ok()) {

                // Get the user data after creation
                $getUsers = Http::withToken($accessToken)->get(self::$userUrl, [
                    'search' => $user->Email
                ]);
                $userData = json_decode($getUsers->body());
                $userId = $userData[0]->id;

                // Enable MFA
                if ($request->EnableMFA !== null && $request->EnableMFA == User::MFA_ENABLED) {
                    Http::withToken($accessToken)->put(self::$userUrl .'/' . $userId, [
                        "requiredActions" => [
                            "CONFIGURE_TOTP"
                        ]
                    ]);
                }
                // Disable MFA
                if ($request->EnableMFA !== null && $request->EnableMFA == User::MFA_DISABLED) {
                    $credentialsUrl = self::$userUrl .'/' . $userId . '/credentials';
                    $credentials = Http::withToken($accessToken)->get($credentialsUrl);
                    $credentials = json_decode($credentials->body());

                    $otpItems = collect($credentials)
                        ->filter(fn($item) => $item->type === 'otp')
                        ->first();
                    if (!empty($otpItems)) {
                        $credentialId = $otpItems->id;
                        Http::withToken($accessToken)->delete($credentialsUrl.'/'.$credentialId);
                    }
                }
            }
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }

    }

    public function logout($request)
    {
        try {

            // Request an access token using client credentials
            $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Check if the token request was successful
            if ($tokenResponse->ok()) {
                // Construct the URL for Keycloak sessions
                $sessionUrl = self::$realmBaseUrl.'/sessions';

                // Delete the user session
                Http::withToken($accessToken)->delete($sessionUrl.'/'.$request->sessionId);
            }
        } catch (\Exception $e) {
            // Catch and rethrow any exceptions
            throw new \Exception($e->getMessage());
        }
    }

    public function updatePassword($userId, $req)
    {
        try {

            // Request an access token using client credentials
            $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
                'client_id' => config('services.keycloak.client_id'),
                'client_secret' => config('services.keycloak.client_secret'),
                'grant_type' => 'client_credentials',
            ]);

            // Extract the access token from the token response
            $accessToken = json_decode($tokenResponse->body())->access_token;

            // Check if the token request was successful
            if ($tokenResponse->ok()) {

                // Reset the user's password
                Http::withToken($accessToken)->put(self::$userUrl.'/'.$userId.'/reset-password', [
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

    public function updateGroupInKeycloak($request, $user)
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

        // Request an access token using client credentials
        $tokenResponse = Http::asForm()->post(self::$tokenUrl, [
            'client_id' => config('services.keycloak.client_id'),
            'client_secret' => config('services.keycloak.client_secret'),
            'grant_type' => 'client_credentials',
        ]);

        // Extract the access token from the token response
        $accessToken = json_decode($tokenResponse->body())->access_token;
        $groupUrl = self::$realmBaseUrl . '/groups';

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

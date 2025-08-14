<?php

namespace App\Services\v1;

use App\Events\v1\ExportFiles;
use App\Jobs\v1\AcceptContract;
use App\Jobs\v1\AgreeTermsandPrivacy;
use App\Jobs\v1\ClientExists;
use App\Jobs\v1\ContractAlertCreateAccount;
use App\Jobs\v1\CreateAccount;
use App\Mail\SentOtp;
use App\Models\{
    ClientDefaultBehaviour,
    User\User as UserModel,
    User\UserOtp as UserOtpModel,
    User\UserMetaData,
    User\UserInviteEmail as UserInviteEmailModel,
    Clients\Client as ClientModel,
    Clients\ClientRole as ClientRoleModel,
    PasswordReset,
    Setting as SettingModel,
    Partner,
    User\User,
    User\UserInviteEmail,
};
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Models\User\UserClientLink;
use Illuminate\Support\Str;
use App\Mail\InviteTeamMember;
use App\Mail\RegisterPartner;
use Symfony\Component\HttpFoundation\Response;
use App\Mail\ForgotPassword;
use App\Jobs\v1\RegisterUser;
use App\Jobs\v1\ShareAithenticExperience;
use App\Jobs\v1\SystemAlert;
use App\Mail\RegisterMail;
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use App\Models\Company\CompanyDomain;
use App\Models\Partner\Partner as PartnerPartner;
use App\Models\Technology\BrandProductMaster;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Aws\Sns\SnsClient;
use Aws\Exception\AwsException;

class Register
{
    /**
     * store
     *
     */
    public function store($request)
    {
        try {

            //static employeeid as employeeid will be updated
            $request->merge([
                "CreatedAt" => Carbon::now(),
                "EmployeeId" => '1',
                'LinkDate' => now('UTC')->toDateTimeString(),
                'MobileNo' => str_replace([' ', '-'], '', substr($request->MobileNo, strpos($request->MobileNo, ' ') + 1, strlen($request->MobileNo) - 1)),
                'UserStatus' => UserModel::INVITED
            ]);
            $input = $request->all();
            $res = $this->checkUserExists($request);
            $token = Str::random(60);
            if ($res['Status'] === Response::HTTP_OK) {
                //if user updating already created user
                if ($request->UserId) {
                    $user = UserModel::where(['UserId' => $request->UserId])->first();

                    if ($user && $user->UserStatus === UserModel::INVITED)
                        UserModel::where('UserId', $request->UserId)->update($request->only(['FirstName', 'LastName', 'CountryCode', 'MobileNo', 'Email']));
                    elseif (!$user)
                        UserModel::create($input);
                } else {
                    //if user creating new user then UserId will be empty

                    $user = UserModel::updateOrCreate(['Email' => $request->Email], $input);
                }

                RegisterUser::dispatch($input, $user, $token);
            } else {
                UserInviteEmailModel::where(['Email' => $request->Email])->update(['Status' => UserInviteEmailModel::DELETED]);
                UserInviteEmailModel::insert(['Email' => $request->Email, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE]);
            }

            return [
                'Message' => $res['Message'],
                'Token' => $token,
                'UserId' => isset($user) ? $user->UserId : null
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * check if company exists with selected role
     */
    private function checkUserExists($req)
    {
        try {
            if ($req->Type !== UPDATE) {
                $user = UserModel::where('Email', $req->Email)->first();
                if ($user && $user->UserStatus == UserModel::INVITED)
                    return [
                        'Message' => __('message.verification_pending'),
                        'Status' => Response::HTTP_INTERNAL_SERVER_ERROR
                    ];
                $company = Company::where('CompanyName', $req->CompanyName)->first();
                if(!$company) {
                    $company = CompanyDomain::where('CompanyDomainName', substr($req->Email, strpos($req->Email, '@')+1))->first();
                }
                if ($company) {
                    $clientIds = CompanyClientLink::where('CompanyId', $company->CompanyId)->pluck('ClientId')->toArray();
                    $clientExists = ClientModel::whereIn('ClientId', $clientIds)->where('RoleId', $req->RoleId)->first();
                    if ($clientExists && $clientExists->ClientStatus !== ClientModel::CANCELLED)
                        return [
                            'Message' => __('message.client_already_exists'),
                            'Status' => Response::HTTP_INTERNAL_SERVER_ERROR
                        ];
                    return [
                        'Message' => __('message.company_registered'),
                        'Status' => Response::HTTP_OK
                    ];
                }
            }
            return [
                'Message' => __('message.company_registered'),
                'Status' => Response::HTTP_OK
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    /**
     * client role
     *
     */

    public function getClientRoles()
    {
        try {
            $roles = ClientRoleModel::where('ClientRoleId', '!=', ClientRoleModel::ADMIN)->get();
            foreach ($roles as $role) {
                switch ($role->ClientRoleName) {
                    case 'Manufacturer':
                        $role->PartnerDesc = __('message.ManuPartnerDesc');
                        break;
                    case 'Supplier':
                        $role->PartnerDesc = __('message.SuppPartnerDesc');
                        break;
                    case 'Support Partner':
                        $role->PartnerDesc = __('message.SuppPartPartnerDesc');
                        break;
                    case 'End User':
                        $role->PartnerDesc = __('message.EndUserPartnerDesc');
                        break;
                }
            }
            return $roles;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function createAccount($req)
    {
        try {
            $user = UserModel::where('Email', $req->Email)->first();
            $userInvite = UserInviteEmailModel::where(['Token' => $req->Token, 'Email' => $req->Email])->first();
            if ($user && $userInvite) {
                DB::beginTransaction();
                //create record in usermetadata to check 2 factor auth
                $umd = UserMetaData::where(['UserId' => $user->UserId]);
                if($umd->first()) {
                    $umd->update(['EnableEmail' => User::EMAILENABLED, 'EnableMobile' => User::PHONEENABLED]);
                } else {
                    UserMetaData::create(['UserId' => $user->UserId, 'EnableEmail' => User::EMAILENABLED, 'EnableMobile' => User::PHONEENABLED]);
                }
                $data = $user->update(array('Password' => Hash::make($req->Password)));
                $user->update(['UserStatus' => User::Active]);
                ClientModel::join('UserClientLink as ucl', 'ucl.ClientId', 'Client.ClientId')
                    ->where('ucl.UserId', $user->UserId)
                    ->update(['Client.ClientStatus' => ClientModel::ACTIVE]);

                //save created user in keycloak
                KeycloakService::saveUserInKeyCloak($req, $user);

                // create data in ClientDefaultBehaviour table
                ClientDefaultBehaviour::firstOrCreate(
                    [
                        'ClientId' => UserClientLink::where('UserId', $user->UserId)->first()->ClientId,
                    ],
                    [
                    'AutomaticDiscoveredAssets' => '1', // checked by default
                    'MostLikelyProduct' => '1', // checked by default
                    'UpdatedBy' => $user->UserId,
                    'CreatedBy' => $user->UserId
                ]);

                $token = Str::random(60);
                if ($userInvite) {
                    // CompleteAccountSetupMail::dispatch($req->Email, $token); // Disable 'Complete Account Setup' email
                    $clientLink = $user->userClientLink;
                    SystemAlert::dispatch($clientLink->ClientId, $user->UserId, 'Welcome', '', '', $clientLink->userClient->RoleId);
                    ContractAlertCreateAccount::dispatch(
                        $clientLink->userClient->RoleId,
                        $clientLink->userClient->companyClientLink->CompanyId,
                        $clientLink->ClientId,
                        $user->UserId
                    );
                    /* code updated for Invite delete */
                    $userInvite = UserInviteEmail::where(['UserInviteEmailId' => $userInvite->UserInviteEmailId])->update(['Status' => 'Deleted']);

                    if (property_exists('Type', $req) && $req->Type == 'Contract') {
                        UserInviteEmail::insert(['ContractId' => $req->ContractId, 'Status' => 'Active', 'Email' => $req->Email, 'Token' => $token, 'CompanyRoleId' => 1]);
                        AcceptContract::dispatch($req->Email, $token, $req->ContractId);
                    }
                }

                if ($data) {
                    DB::commit();
                    $teamMembers = findTeamMembers($clientLink->ClientId, $user->UserId);
                    // Retrieve BrandProductIds
                    $brandProductIdMicrosoft = retrieveBrandProductId(PRODUCT_M365, BRAND_MICROSOFT);
                    $brandProductIdGoogle = retrieveBrandProductId(PRODUCT_GWS, BRAND_GOOGLE);
                    $brandProductIdAWS = retrieveBrandProductId(PRODUCT_AWS, BRAND_AWS);
                    $brandProductIdSNow = retrieveBrandProductId(PRODUCT_SNOW, BRAND_SNOW);
                    $brandProductIdSentinelOne = retrieveBrandProductId(PRODUCT_SENTINELONE, BRAND_SENTINELONE);
                    // insert product and client data in SipIntegrationClient table
                    // so that M365 data can be synced.

                    $sipProductMicrosoft = DB::connection('mysql_sip')->table('SipIntegrationClient')
                                    ->where([
                                        'ClientId' => $clientLink->ClientId,
                                        'BrandProductId' => $brandProductIdMicrosoft
                                    ])->first();

                    if(!$sipProductMicrosoft) {
                        $brandProducts = [
                            ['BrandProductId' => $brandProductIdMicrosoft],
                            ['BrandProductId' => $brandProductIdGoogle],
                            ['BrandProductId' => $brandProductIdAWS],
                            ['BrandProductId' => $brandProductIdSNow],
                            ['BrandProductId' => $brandProductIdSentinelOne]
                        ];
                        $clientId = $clientLink->ClientId;
                        // Inserting connection data into SipIntegrationClient table with helper function
                        insertConnectionData($clientId, $brandProducts, $clientLink);
                    }
                    $updatedUserObject = (object)['UserId' => $user->UserId, 'UserStatus' => User::Active];
                    foreach ($teamMembers as $member) {
                        ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$req->all(),
                                                $user, UPDATE, $member, $updatedUserObject);
                    }
                } else {
                    DB::rollBack();
                }


                return true;
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //verify-otp
    public function verifyOtp($otp)
    {
        try {
            if ($otp) {
                $date = date_create($otp->UpdatedAt);
                $time = (date_format(Carbon::now(), "U") - date_format($date, "U")) / 60;

                if ($time <= OTP_EXPIRED_TIME) {
                    return true;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //send otp
    public function sendOtp($request)
    {
        try {
            $response = null;
            $user = UserModel::with('userOtp')->where('Email', $request->Email)->leftjoin('UserMetadata', 'UserMetadata.UserId', '=', 'User.UserId')->select('User.UserId', 'UserMetadata.EnableMobile', 'UserMetadata.EnableEmail')->first();
            $random_no = random_int(100000, 999999);
            // check if phone enabled
            if ($user) {
                //send otp if user enabled phone / email or it is not login
                if (is_null($user->EnableMobile) || $user->EnableMobile == UserModel::PHONEENABLED || is_null($user->EnableEmail) || $user->EnableEmail == UserModel::EMAILENABLED || !$request->has('Login')) {
                    $response = $this->updateOtp($user, $random_no);
                    //send otp on phone if phone enabled or it is not login
                    if (is_null($user->EnableMobile) || $user->EnableMobile == UserModel::PHONEENABLED || !$request->has('Login')) {
                        $accessKeyId    = config('services.sns.key'); /** AWS SNS Access Key ID */
                        $secret = config('services.sns.secret'); /** AWS SNS Secret Access Key */
                        $region = config('services.sns.region'); /** AWS SNS region */

                        /** Create SNS Client By Passing Credentials */
                        $snsClient = new SnsClient([
                            'region' => $region,
                            'version' => 'latest',
                            'credentials' => [
                                'key'    => $accessKeyId,
                                'secret' => $secret,
                            ],
                        ]);

                        /** Send message to user */
                        $result = $snsClient->publish([
                            /** Message and phone number you would like to deliver */
                            'Message' => $random_no . ' : Your authorized OTP. aithentic',
                            'MessageAttributes' => [
                                'SenderId' => [
                                    'DataType' => 'String',
                                    'StringValue' => config('app.SNS_NUMBER'),
                                ],
                            ],
                            'PhoneNumber' => $request->get('CountryCode') . $request->get('MobileNo'),
                        ]);
                        //return from here if email not enabled and it is login section
                        if (!is_null($user->EnableEmail) && !is_null($user->EnableMobile) && $user->EnableEmail == UserModel::EMAILDISABLED && $request->has('Login')) {
                            return $response;
                        }
                    }

                        //send email otp if email enabled / email is null for old users / it is not login
                    if (is_null($user->EnableEmail) || $user->EnableEmail == UserModel::EMAILENABLED || !$request->has('Login')) {
                        Mail::send(new SentOtp($random_no, $request->Email, $request->changePassword));
                        return $response;
                    }
                }
            } else {
                return $response;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function updateOtp($user, $random_no)
    {
        try {
            $otp = UserOtpModel::where('UserId', $user->UserId)->first();
            if ($otp) {
                $res = UserOtpModel::where('UserId', $user->UserId)->update(['Otp' => $random_no, 'Time' => date('H:i:s')]);
            } else {
                $userOtpData = UserOtpModel::create(['Otp' => $random_no, 'Time' => date('H:i:s'), 'UserId' => $user->UserId]);
                $res = $userOtpData->UserId;
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function updateEmail($req)
    {
        try {
            DB::beginTransaction();
            $rec = UserModel::where('Email', $req->OldEmail);
            $data = $rec->update(array('Email' => $req->Email));
            $token = Str::random(60);
            if ($data) {
                UserInviteEmailModel::where('Email', $req->OldEmail)->update(['Email' => $req->Email, 'token' => $token]);
                Mail::send(new RegisterMail($req->all(), $token));
                DB::commit();
                return true;
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    public function resendEmail($req)
    {
        try {
            $token = Str::random(60);
            $details = UserModel::join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Client as c', 'c.ClientId', '=', 'ucl.ClientId')
                ->where(['Email' => $req->Email, 'RoleId' => $req->RoleId])->first();
            $response = UserInviteEmailModel::where(['Email' => $req->Email, 'Token' => $req->Token])->update(['Status' => UserInviteEmailModel::DELETED]);
            if ($response) {
                $userInvite = UserInviteEmailModel::insert(['Email' => $req->Email, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                if ($userInvite) {
                    Mail::send(new RegisterMail($details, $token));
                    return [
                        'Token' => $token,
                        'UserId' => $details->UserId
                    ];
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * send email to subscriber/admin of selected company and role
     */
    public function clientExistsMail($req)
    {
        try {
            $roleName = ClientRoleModel::where('ClientRoleId', $req->RoleId)->first()->ClientRoleName;
            //fetch company from domainname
            $company = CompanyDomain::where('CompanyDomainName', substr($req->Email, strpos($req->Email, '@')+1))->first();
            // if domain company already exists then send email to domain company
            if($company) {
                $company = Company::find($company->CompanyId);
            }
            //else send to CompanyName
            $clientId = \DB::table('v_CompanyClientLink')->where(['CompanyName' => $company ? $company->CompanyName : $req->CompanyName, 'ClientRoleName' => $roleName])->first()->ClientId;
            $receivers = UserClientLink::where('ClientId', $clientId)
                ->join('UserRoleLink as url', 'url.UserId', '=', 'UserClientLink.UserId')
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->whereIn('url.RoleId', [UserRole::ADMIN, UserRole::SUPPORTSUBSCRIBER, UserRole::ENDUSERSUBSCRIBER, UserRole::SUPPORTADMIN, UserRole::MANUADMIN, UserRole::MANUSUBSCRIBER, UserRole::SUPPLIERADMIN, UserRole::SUPPLIERSUBSCRIBER])
                ->pluck('u.Email')->toArray();
            foreach($receivers as $receiver) {
                ClientExists::dispatch($req->FirstName, $req->LastName, $req->MobileNo, $req->Email, $receiver);
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //otp exist
    public function otpExist($request)
    {
        try {
            $user = UserModel::where('Email', $request->Email)->first();
            if ($user && $request->Otp) {
                $userOtp = UserOtpModel::where(['Otp' => $request->Otp, 'UserId' => $user->UserId])->first();
                return $userOtp;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function UpdateProfileValue()
    {
        try {
            $clientId = UserClientLink::where('UserId', auth('api')->user()->UserId)->first()->ClientId;
            ClientModel::where('ClientId', $clientId)->update(['ProfileComplete' => ClientModel::Complete]);
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //check if link expired
    public function linkExpired($req)
    {
        try {
            $userEmail = UserInviteEmailModel::where([
                'Email' => $req->Email,
                'Token' => $req->Token,
                'Status' => UserInviteEmailModel::ACTIVE
            ])->first();
            if ($userEmail) {
                //Do not expire invoice payment page on the basis of time only consider it as expired if its status is changed
                if ($userEmail->MailType !== UserInviteEmail::PAYMENT && Carbon::createFromFormat('Y-m-d H:i:s', $userEmail->CreatedAt)->addMinutes(config('app.member_link_expire'))->toDateTimeString() < Carbon::now('UTC')->toDateTimeString()) {
                    UserInviteEmailModel::where(['Email' => $req->Email, 'Token' => $req->Token])->update(['Status' => 'Deleted']);
                    return [
                        'token' => $userEmail->Token,
                        'message' => __('message.link_expired'),
                        'status' => Response::HTTP_GONE,
                    ];
                } else {
                    return [
                        'token' => $userEmail->Token,
                        'message' => __('message.link_not_expired'),
                        'status' => Response::HTTP_OK
                    ];
                }
            } else {
                return [
                    'token' => '',
                    'message' => __('message.link_expired'),
                    'status' => Response::HTTP_GONE,
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //update two factor auth
    //check with old status, whichever is different means that is updated
    public function updateTwoFactor($req)
    {
        try {
            $oldRes = UserMetaData::where('UserId', auth('api')->user()->UserId)->first();
            $res = UserMetaData::updateOrInsert(['UserId' => auth('api')->user()->UserId], $req->all());
            if ($res && !$oldRes) {
                if (!$req->EnableEmail)
                    return __('message.email_two_factor_updated');
                return __('message.mobile_two_factor_updated');
            } else if ($res && $oldRes) {
                if ($req->EnableEmail != $oldRes->EnableEmail)
                    return __('message.email_two_factor_updated');
                else if ($req->EnableMobile != $oldRes->EnableMobile)
                    return __('message.mobile_two_factor_updated');
                return false;
            }
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    //resend link
    public function resendLink($request)
    {
        try {
            DB::beginTransaction();
            $token = Str::random(60);
            if ($request->filled('Email')) {
                if ($request->Type == 'Reset-Password') {
                    $response = PasswordReset::where(['Email' => $request->Email])->delete();
                    if ($response) {
                        $pass = PasswordReset::updateOrInsert(
                            ['Email' => $request->Email],
                            ['Token' => $token, 'CreatedAt' => Carbon::now('UTC')]
                        );

                        if ($pass) {
                            Mail::send(new ForgotPassword($request->Email, $token));
                            DB::commit();
                            return true;
                        }
                    }
                } else {
                    $response = UserInviteEmailModel::where('Email', $request->Email)->delete();
                    if ($response) {
                        $userInvite = UserInviteEmailModel::Insert(['Email' => $request->Email, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                        if ($userInvite) {
                            if ($request->Type == UserInviteEmailModel::TeamMember) {
                                Mail::send(new InviteTeamMember($request->Email, $token, 'TeamMember'));
                            } elseif ($request->Type == UserInviteEmailModel::Partner) {
                                if ($request->Mode == 'register') {
                                    Mail::send(new RegisterPartner($request->get('Email'), $request->get('RoleId'), $request->get('MobileNo'), $request->get('CountryIso'), $request->get('CompanyName'), $token));
                                } else {
                                    Mail::send(new RegisterMail($request->all(), $token, 'Partner'));
                                }
                            } else {
                                Mail::send(new RegisterMail($request->all(), $token));
                            }
                            DB::commit();
                            return true;
                        }
                    }
                }
            }
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //user agreed terms and condition
    public function agreePrivacyPolicyAndTermsOfUse($userId)
    {
        AgreeTermsandPrivacy::dispatch($userId);
    }

    /**
     * get privacy policy or terms
     * @return collection
     */
    public function getPrivacyPolicyOrTermsAndConditions($type = null)
    {
        try {
            if ($type == "privacy") {
                $terms = SettingModel::where('Type', SettingModel::PRIVACY)->first();
            } else {
                $terms = SettingModel::where('Type', SettingModel::TERMS)->first();
            }
            return $terms ? $terms->Text : '';
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Send invitation email for aithentic experience
     */
    public function shareAithenticExperience($req)
    {
        try {
            ShareAithenticExperience::dispatch($req->Email, auth('api')->user()->FirstName . ' ' . auth('api')->user()->LastName, auth('api')->user()->Email);
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

}

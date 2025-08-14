<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Jobs\v8\AcceptContract;
use App\Jobs\v8\AgreeTermsandPrivacy;
use App\Jobs\v8\ClientExists;
use App\Jobs\v8\ContractAlertCreateAccount;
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
use App\Jobs\v8\RegisterUser;
use App\Jobs\v8\ShareAithenticExperience;
use App\Jobs\v8\SystemAlert;
use App\Mail\RegisterMail;
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use App\Models\Company\CompanyDomain;
use App\Models\User\UserRole;
use Illuminate\Support\Facades\Hash;
use Aws\Sns\SnsClient;
use App\Services\Traits\v8\RegisterTrait;

class Register
{
    use RegisterTrait;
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
                'MobileNo' => str_replace(
                    [' ', '-'],
                    '',
                    substr(
                        $request->MobileNo,
                        strpos($request->MobileNo, ' ') + 1,
                        strlen($request->MobileNo) - 1
                    )
                ),
                'UserStatus' => UserModel::INVITED
            ]);

            $input = $request->all();
            $res = $this->checkUserExists($request);
            $token = Str::random(60);

            if ($res['Status'] === Response::HTTP_OK) {
                //if user updating already created user
                if ($request->UserId) {
                    $user = UserModel::where(['UserId' => $request->UserId])->first();

                    if ($user && $user->UserStatus === UserModel::INVITED) {
                        UserModel::where('UserId', $request->UserId)
                            ->update($request->only(['FirstName', 'LastName', 'CountryCode', 'MobileNo', 'Email']));
                    } else {
                        UserModel::create($input);
                    }
                } else {
                    //if user creating new user then UserId will be empty
                    $user = UserModel::updateOrCreate(
                        ['Email' => $request->Email],
                        $input
                    );
                }

                RegisterUser::dispatch($input, $user, $token);
                getHelperFunctions()->logEmailSent('RegisterUser', $user, null);
            } else {
                UserInviteEmailModel::where(['Email' => $request->Email])
                    ->update(['Status' => UserInviteEmailModel::DELETED]);

                UserInviteEmailModel::insert([
                    'Email' => $request->Email,
                    'Token' => $token,
                    'CreatedAt' => Carbon::now('UTC'),
                    'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE
                ]);
            }

            return [
                'Message' => $res['Message'],
                'Token' => $token,
                'UserId' => isset($user) ? $user->UserId : null
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * check if company exists with selected role
     */
    private function checkUserExists($req)
    {
        try {
            if ($req->Type !== UPDATE) {
                $user = UserModel::where('Email', $req->Email)
                    ->first();

                if ($user && $user->UserStatus == UserModel::INVITED) {
                    return [
                        'Message' => __('message.verification_pending'),
                        'Status' => Response::HTTP_INTERNAL_SERVER_ERROR
                    ];
                }

                $company = Company::where('CompanyName', $req->CompanyName)
                    ->first();

                if (!$company) {
                    $company = CompanyDomain::where('CompanyDomainName', substr(
                        $req->Email,
                        strpos($req->Email, '@') + 1
                    ))
                        ->first();
                }

                if ($company) {
                    $clientIds = CompanyClientLink::where('CompanyId', $company->CompanyId)
                        ->pluck('ClientId')
                        ->toArray();

                    $clientExists = ClientModel::whereIn('ClientId', $clientIds)
                        ->where('RoleId', $req->RoleId)
                        ->first();

                    if ($clientExists && $clientExists->ClientStatus !== ClientModel::CANCELLED) {
                        return [
                            'Message' => __('message.client_already_exists'),
                            'Status' => Response::HTTP_INTERNAL_SERVER_ERROR
                        ];
                    }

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
            throw new \Exception($e->getMessage()); //NOSONAR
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
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function createAccount($req) //NOSONAR
    {
        try {
            $user = UserModel::where('Email', $req->Email)
                ->first();

            $userInvite = UserInviteEmailModel::where([
                'Token' => $req->Token,
                'Email' => $req->Email
            ])
                ->first();

            if ($user && $userInvite) {
                DB::beginTransaction();

                // Create record in usermetadata to check 2 factor auth
                $umd = UserMetaData::where([
                    'UserId' => $user->UserId
                ]);

                if ($umd->first()) {
                    $umd->update([
                        'EnableEmail' => User::EMAILENABLED,
                        'EnableMobile' => User::PHONEENABLED
                    ]);
                } else {
                    UserMetaData::create([
                        'UserId' => $user->UserId,
                        'EnableEmail' => User::EMAILENABLED,
                        'EnableMobile' => User::PHONEENABLED,
                        'EnableMFA' => $req->EnableMFA ? User::MFA_ENABLED : User::MFA_DISABLED
                    ]);
                }
                $data = $user->update(
                    array(
                        'Password' => Hash::make($req->Password)
                    )
                );
                $user->update([
                    'UserStatus' => User::ACTIVE
                ]);

                ClientModel::join('UserClientLink as ucl', 'ucl.ClientId', 'Client.ClientId')
                    ->where('ucl.UserId', $user->UserId)
                    ->update([
                        'Client.ClientStatus' => ClientModel::ACTIVE
                    ]);

                // Save created user in Keycloak
                $keycloakService = new KeycloakService();
                $keycloakService->saveUserInKeyCloak($req, $user);

                // Create data in ClientDefaultBehaviour table
                ClientDefaultBehaviour::firstOrCreate(
                    [
                        'ClientId' => UserClientLink::where('UserId', $user->UserId)
                            ->first()->ClientId
                    ],
                    [
                        'AutomaticDiscoveredAssets' => '1', // Checked by default
                        'MostLikelyProduct' => '1', // Checked by default
                        'UpdatedBy' => $user->UserId,
                        'CreatedBy' => $user->UserId
                    ]
                );

                $token = Str::random(60);

                if ($userInvite) {
                    // CompleteAccountSetupMail::dispatch($req->Email, $token); // Disable 'Complete Account Setup' email
                    $clientLink = $user->userClientLink;

                    SystemAlert::dispatch(
                        $clientLink->ClientId,
                        $user->UserId,
                        'Welcome',
                        '',
                        '',
                        $clientLink->userClient->RoleId
                    );
                    getHelperFunctions()->logEmailSent('alertSourceType-createAccount', $clientLink->ClientId, null);

                    ContractAlertCreateAccount::dispatch(
                        $clientLink->userClient->RoleId,
                        $clientLink->userClient->companyClientLink->CompanyId,
                        $clientLink->ClientId,
                        $user->UserId
                    );

                    // Update invite status
                    $userInvite = UserInviteEmail::where([
                        'UserInviteEmailId' => $userInvite->UserInviteEmailId
                    ])
                        ->update(['Status' => 'Deleted']);

                    if (property_exists($req, 'Type') && $req->Type == 'Contract') {
                        UserInviteEmail::insert([
                            'ContractId' => $req->ContractId,
                            'Status' => 'Active',
                            'Email' => $req->Email,
                            'Token' => $token,
                            'CompanyRoleId' => 1
                        ]);
                        AcceptContract::dispatch(
                            $req->Email,
                            $token,
                            $req->ContractId
                        );
                    }
                }

                if ($data) {
                    DB::commit();

                    $teamMembers = findTeamMembers($clientLink->ClientId, $user->UserId);
                    $this->createConnectors($clientLink);

                    $updatedUserObject = (object)[
                        'UserId' => $user->UserId,
                        'UserStatus' => User::ACTIVE
                    ];

                    foreach ($teamMembers as $member) {
                        ExportFiles::dispatch(
                            TEAM_MEMBER_DETAILS_SOCKET,
                            (object)$req->all(),
                            $user,
                            UPDATE,
                            $member,
                            $updatedUserObject
                        );
                    }
                } else {
                    DB::rollBack();
                }

                return true;
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //send otp
    public function sendOtp($request)
    {
        try {
            $response = null;

            $user = UserModel::with('userOtp')
                ->where('Email', $request->Email)
                ->leftJoin('UserMetadata', 'UserMetadata.UserId', '=', 'User.UserId')
                ->select(
                    'User.UserId',
                    'UserMetadata.EnableMobile',
                    'UserMetadata.EnableEmail'
                )
                ->first();

            $random_no = random_int(100000, 999999);

            // Check if phone is enabled
            if ($user) {
                // Send OTP if user enabled phone/email or it is not login
                $enableMobile = is_null($user->EnableMobile) || $user->EnableMobile == UserModel::PHONEENABLED;
                $enableEmail = is_null($user->EnableEmail) || $user->EnableEmail == UserModel::EMAILENABLED;

                if (($enableMobile || $enableEmail) || !$request->has('Login')) {
                    $response = $this->updateOtp($user, $random_no);
                }

                // Send OTP on phone if phone enabled or it is not login
                if (
                    is_null($user->EnableMobile)
                        || $user->EnableMobile == UserModel::PHONEENABLED
                        || !$request->has('Login')
                ) {
                    $accessKeyId = config('services.sns.key');
                    $secret = config('services.sns.secret');
                    $region = config('services.sns.region');

                    $snsClient = new SnsClient([
                        'region' => $region,
                        'version' => 'latest',
                        'credentials' => [
                            'key' => $accessKeyId,
                            'secret' => $secret,
                        ],
                    ]);

                    $snsClient->publish([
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

                    // Return from here if email not enabled and it is login section
                    if (
                        !is_null($user->EnableEmail)
                        && !is_null($user->EnableMobile)
                        && $user->EnableEmail == UserModel::EMAILDISABLED
                        && $request->has('Login')
                    ) {
                        return $response;
                    }
                }

                // Send email OTP if email enabled / email is null for old users / it is not login
                if (
                    is_null($user->EnableEmail)
                    || $user->EnableEmail == UserModel::EMAILENABLED
                    || !$request->has('Login')
                ) {
                    Mail::send(new SentOtp($random_no, $request->Email, $request->changePassword));
                    getHelperFunctions()->logEmailSent('register-SentOtp', $request->Email, null);
                    return $response;
                }
            } else {
                return $response;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    public function updateOtp($user, $random_no)
    {
        try {
            $otp = UserOtpModel::where('UserId', $user->UserId)
                ->first();

            if ($otp) {
                $res = UserOtpModel::where('UserId', $user->UserId)
                    ->update([
                        'Otp' => $random_no,
                        'Time' => date('H:i:s')
                    ]);
            } else {
                $userOtpData = UserOtpModel::create([
                    'Otp' => $random_no,
                    'Time' => date('H:i:s'),
                    'UserId' => $user->UserId
                ]);
                $res = $userOtpData->UserId;
            }

            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function updateEmail($req)
    {
        try {
            DB::beginTransaction();

            $rec = UserModel::where('Email', $req->OldEmail);
            $data = $rec->update([
                'Email' => $req->Email
            ]);

            $token = Str::random(60);

            if ($data) {
                UserInviteEmailModel::where('Email', $req->OldEmail)
                    ->update([
                        'Email' => $req->Email,
                        'token' => $token
                    ]);

                Mail::send(new RegisterMail($req->all(), $token));
                getHelperFunctions()->logEmailSent('RegisterMail-updateEmail', $req->all(), null);
                DB::commit();
                return true;
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function resendEmail($req)
    {
        try {
            $token = Str::random(60);

            $details = UserModel::join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Client as c', 'c.ClientId', '=', 'ucl.ClientId')
                ->where([
                    'Email' => $req->Email,
                    'RoleId' => $req->RoleId
                ])
                ->first();

            $response = UserInviteEmailModel::where([
                'Email' => $req->Email,
                'Token' => $req->Token
            ])
                ->update(['Status' => UserInviteEmailModel::DELETED]);

            if ($response) {
                $userInvite = UserInviteEmailModel::insert([
                    'Email' => $req->Email,
                    'Token' => $token,
                    'CreatedAt' => Carbon::now('UTC'),
                    'CompanyRoleId' => 1
                ]);

                if ($userInvite) {
                    Mail::send(new RegisterMail($details, $token));
                    getHelperFunctions()->logEmailSent('RegisterMail-resendEmail', $details, null);
                    return [
                        'Token' => $token,
                        'UserId' => $details->UserId
                    ];
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * send email to subscriber/admin of selected company and role
     */
    public function clientExistsMail($req)
    {
        try {
            $roleName = ClientRoleModel::where('ClientRoleId', $req->RoleId)
                ->first()
                ->ClientRoleName;

            // Fetch company from domain name
            $domainName = substr($req->Email, strpos($req->Email, '@') + 1);
            $company = CompanyDomain::where('CompanyDomainName', $domainName)
                ->first();

            // If domain company already exists, then send email to domain company
            if ($company) {
                $company = Company::find($company->CompanyId);
            }

            // Else send to CompanyName
            $companyName = $company ? $company->CompanyName : $req->CompanyName;
            $clientId = DB::table('v_CompanyClientLink')
                ->where([
                    'CompanyName' => $companyName,
                    'ClientRoleName' => $roleName
                ])
                ->first()
                ->ClientId;

            $receivers = UserClientLink::where('ClientId', $clientId)
                ->join('UserRoleLink as url', 'url.UserId', '=', 'UserClientLink.UserId')
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->whereIn('url.RoleId', [
                    UserRole::ADMIN,
                    UserRole::SUPPORTSUBSCRIBER,
                    UserRole::ENDUSERSUBSCRIBER,
                    UserRole::SUPPORTADMIN,
                    UserRole::MANUADMIN,
                    UserRole::MANUSUBSCRIBER,
                    UserRole::SUPPLIERADMIN,
                    UserRole::SUPPLIERSUBSCRIBER
                ])
                ->pluck('u.Email')
                ->toArray();

            foreach ($receivers as $receiver) {
                getHelperFunctions()->logEmailSent('ClientExists', $receiver, $exception = null);
                ClientExists::dispatch(
                    $req->FirstName,
                    $req->LastName,
                    $req->MobileNo,
                    $req->Email,
                    $receiver
                );
            }

            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    //otp exist
    public function otpExist($request)
    {
        try {
            $user = UserModel::where('Email', $request->Email)->first();

            if ($user && $request->Otp) {
                $otpConditions = [
                    'Otp' => $request->Otp,
                    'UserId' => $user->UserId
                ];

                return UserOtpModel::where($otpConditions)->first();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function updateProfileValue()
    {
        try {
            $userId = auth('api')->user()->UserId;
            $clientId = UserClientLink::where('UserId', $userId)
                ->first()
                ->ClientId;

            ClientModel::where('ClientId', $clientId)
                ->update(['ProfileComplete' => ClientModel::COMPLETE]);

            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //update two factor auth
    //check with old status, whichever is different means that is updated
    public function updateTwoFactor($req) {
        try {
            $oldRes = UserMetaData::where('UserId', auth('api')->user()->UserId)->first();
            $res = UserMetaData::updateOrInsert(['UserId' => auth('api')->user()->UserId], $req->all());
            $keycloakService = new KeycloakService();
            $keycloakService->updateMfaSetting($req, auth('api')->user());
            $message = false;
            if ($res && !$oldRes) {
                if ($req->EnableEmail) {
                    $message = __('message.email_two_factor_updated');
                } elseif ($req->EnableMobile) {
                    $message = __('message.mobile_two_factor_updated');
                } else {
                    $message = __('message.mfa_updated');
                }
            } elseif ($res && $oldRes) {
                if ($req->EnableEmail != $oldRes->EnableEmail) {
                    $message = __('message.email_two_factor_updated');
                } elseif ($req->EnableMobile != $oldRes->EnableMobile) {
                    $message = __('message.mobile_two_factor_updated');
                } elseif ($req->EnableMFA != $oldRes->EnableMFA) {
                    $message = __('message.mfa_updated');
                } else {
                    $message = false;
                }
            } else {
                $message = false;
            }
            return $message;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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
                            getHelperFunctions()->logEmailSent('Register-ForgotPassword', $request->Email, null);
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
                                    getHelperFunctions()->logEmailSent('RegisterPartner-resendLink', $request->get('Email'), null);
                                } else {
                                    Mail::send(new RegisterMail($request->all(), $token, 'Partner'));
                                    getHelperFunctions()->logEmailSent('RegisterMail-resendLink', $request->get('Email'), null);
                                }
                            } else {
                                Mail::send(new RegisterMail($request->all(), $token));
                                getHelperFunctions()->logEmailSent('RegisterMail-resendLink', $request->get('Email'), null);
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
            throw new \Exception($e->getMessage()); //NOSONAR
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
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Send invitation email for aithentic experience
     */
    public function shareAithenticExperience($req)
    {
        try {
            $user = auth('api')->user();
            $fullName = $user->FirstName . ' ' . $user->LastName;
            $email = $user->Email;
            getHelperFunctions()->logEmailSent('shareAithenticExperience', $user->Email, $exception = null);
            ShareAithenticExperience::dispatch(
                $req->Email,
                $fullName,
                $email
            );

            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

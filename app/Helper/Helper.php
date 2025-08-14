<?php

use App\Models\Address\AddressBook;
use App\Models\Clients\Client;
use App\Models\Clients\ClientMessage;
use App\Models\Clients\ClientRole;
use App\Models\Company\Company;
use App\Models\Company\CompanyBrand;
use App\Models\Company\CompanyDomain;
use App\Models\Contract\Contract;
use App\Models\Functions;
use App\Models\DateFormat;
use App\Models\MacAddressItemTechLink;
use App\Models\ItemTechMacSourceLink;
use App\Models\OCS\TagClientLink;
use App\Models\Partner\Partner;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Permission\Module;
use App\Models\Technology\ItemTech;
use App\Models\Transaction\Plan;
use App\Models\Transaction\PlanSlot;
use App\Models\Transaction\Subscription;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use App\Services\v8\Authenticate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use app\Models\TimeZone;
use Aws\Scheduler\SchedulerClient;
use Aws\SecretsManager\SecretsManagerClient;
use App\Models\Technology\BrandProductMaster;
use App\Models\SipIntegrationClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use App\Models\LocationType as LocationModel;
use App\Models\MacAddressModel;
use app\Helper\CommonHelper;

const ACTIVE = 'Active';
const IN_PROGRESS = 'InProgress';
const INACTIVE = 'Inactive';

if (!function_exists('domainExists')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function domainExists($companyId, $domain) {
        try {
            $domains = [];
            foreach ($domain as $dom) {
                $cleanedDomain = str_replace(
                    ['www.', HTTP, HTTPS, HTTPS_WWW, HTTP_WWW],
                    '',
                    $dom
                );
                array_push($domains, (string)$cleanedDomain);
            }
            return CompanyDomain::whereIn('CompanyDomainName', $domains)
                ->where('CompanyId', '<>', $companyId)
                ->where('CompanyDomainStatus', '<>', ItemTech::DELETED)
                ->first();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('encryptDecrypt')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function encryptDecrypt($action, $string) {
        try {
            $output = false;
            $encrypt_method = "AES-256-CBC";
            $secret_key = env('SECRET_KEY', 'wiw3g716qXYY29HUzzdOtvSfNkb7n5PN');
            $secret_iv = env('SECRET_IV', 'kIksnotLbVZ71hW4mtnL4RFSyar3l6a8');
            // hash
            $key = hash('sha256', $secret_key);
            // iv - encrypt method AES-256-CBC expects 16 bytes - else you will get a warning
            $iv = substr(hash('sha256', $secret_iv), 0, 16);

            if ($action == 'encrypt') {
                $output = openssl_encrypt(
                    $string,
                    $encrypt_method,
                    $key,
                    0,
                    $iv
                );
                $output = base64_encode($output);
            } elseif ($action == 'decrypt') { //NOSONAR
                $output = openssl_decrypt(
                    base64_decode($string),
                    $encrypt_method,
                    $key,
                    0,
                    $iv
                );
            }

            return $output;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

//get document
if (!function_exists('getFunctionNameById')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getFunctionNameById($id) {
        try {
            $function = Functions::where('FunctionId', $id)
                ->first();
            return $function->Name ?? '';
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

//update user redis
if (!function_exists('updateUserRedis')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function updateUserRedis($userId) {
        try {
            $userDetails = User::find($userId);
            $user = User::find($userId);
            $updatedDetails = (new Authenticate())->userDetails($userDetails);

            Redis::set(
                'user:' . $userId,
                json_encode(collect($user)->merge($updatedDetails))
            );
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('usercurrentTimezone')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function usercurrentTimezone($timezoneId) {
        try {
            return Timezone::find($timezoneId);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('getAttributeAccepted')) {
    /**
     * @SuppressWarnings("php:S2007","php:S134","php:S1821")
     */
    function getAttributeAccepted($attributeId, $type, $name = null, $value = null) {
        try {
            switch ($type) {
                case 'DateTime':
                    $dateFormat = getDateFormat();
                    $response = ["Please enter $dateFormat date format"];
                    break;

                case 'Decimal':
                case 'Numeric':
                    $response = ['number'];
                    break;

                case 'Varchar':
                    if ($attributeId === 'Status') {
                        $response = ['Active', 'Inactive', 'Deleted'];
                    } elseif (in_array($attributeId, ['RenewalDate', 'LastPaymentDate'])) {
                        $response = ['date'];
                    } else {
                        $response = ['alphanumeric'];
                    }
                    break;

                case 'DropDown':
                    if (
                        ($attributeId == 2 && $name == 'ExpenseType') ||
                        ($attributeId == 4 && $name == 'Chargeable basis')
                    ) {
                        $response = $value;
                    } elseif ($attributeId == 3) {
                        $response = ['alphanumeric'];
                    } else {
                        $response = ['alphanumeric'];
                    }
                    break;

                default:
                    $response = ['alphanumeric'];
            }

            return $response;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('getFromDateAttribute')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getFromDateAttribute($value) {
        try {
            return \Carbon\Carbon::parse($value)
                ->format(DateFormat::M_D_Y);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('validateDate')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function validateDate($date, $format) {
        try {
            $format = ($format == 'MM/DD/YYYY')
                ? DateFormat::M_D_Y
                : DateFormat::D_M_Y;

            $d = DateTime::createFromFormat($format, $date);
            return $d && $d->format($format) == $date;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('arraySortByColumn')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function arraySortByColumn(&$arr, $col, $dir = SORT_ASC) {
        try {
            $sortCol = [];
            foreach ($arr as $key => $row) {
                $sortCol[$key] = $row[$col];
            }

            array_multisort($sortCol, $dir, $arr);
            return $arr;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('encrypt')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function encrypt($base64string, $string) {
        $method = "AES-256-CBC";
        $key = hash('sha256', $string, true);
        $iv = openssl_random_pseudo_bytes(16);

        $ciphertext = openssl_encrypt(
            $base64string,
            $method,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        $hash = hash_hmac(
            'sha256',
            $ciphertext . $iv,
            $key,
            true
        );

        return $iv . $hash . $ciphertext;
    }
}

if (!function_exists('trimDomain')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function trimDomain($urls) {
        $newurls = [];
        foreach ($urls as $url) {
            if (str_starts_with($url, 'www.')) {
                $url = str_replace('www.', '', $url);
            }
            array_push($newurls, $url);
        }

        return str_replace(
            [HTTPS_WWW, HTTP_WWW, HTTP, HTTPS],
            '',
            $newurls
        );
    }
}

if (!function_exists('getContracts')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getContracts($clientId, $statuses) {
        return Contract::where(fn($q) => $q->where('ClientIdFrom', $clientId)
            ->orWhere('ClientIdTo', $clientId))
            ->where('ContractStatusId', $statuses)
            ->count();
    }
}

if (!function_exists('cancelSubscription')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function cancelSubscription($subscriptionId) {
        return (new \Stripe\StripeClient(config('app.STRIPE_SECRET')))
            ->subscriptions->cancel(
                $subscriptionId,
                []
            );
    }
}

if (!function_exists('purchaseSubscription')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function purchaseSubscription($client) {
        try {
            $items = [];
            $plan = Plan::find($client->PlanId);
            $planSlot = PlanSlot::find($client->PlanSlotId);
            if ($client->BillingType == Plan::MONTH) {
                $priceId = $plan->PlanTypeId == COMMERCIAL ? $plan->MonthPriceId : $planSlot->MonthPriceId;
            } else {
                $priceId = $plan->PlanTypeId == COMMERCIAL ? $plan->YearPriceId : $planSlot->YearPriceId;
            }
            $stripeClient = new \Stripe\StripeClient(config('app.STRIPE_SECRET'));
            array_push($items, ['price' => $priceId]);

            return $stripeClient->subscriptions->create([
                'customer' => $client->CustomerStripeId,
                'items' => [$items]
            ]);
        } catch (\Stripe\Exception\CardException $e) {
            throw new \Stripe\Exception\CardException($e->getMessage());
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('getTechnologies')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getTechnologies($clientId, $statuses) {
        try {
            if (Client::find($clientId)->RoleId != ClientRole::ENDUSER) {
                $contractIds = Contract::where('CompanyIdTo', auth('api')->user()->userClientLink->CompanyId)
                    ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->where('ct.ClientRoleIdTo', auth('api')->user()->userClientLink->userClient->RoleId)
                    ->pluck('ContractId')->toArray();

                $contractItems = DB::table('ContractItemTech')
                    ->whereIn('ContractId', $contractIds)
                    ->pluck('ItemTechId')->toArray();

                return ItemTech::select('ItemTechId')
                    ->where(fn($q) => $q->whereIn('ItemTechId', $contractItems))
                    ->whereNotIn('LifeCycleStatusId', $statuses)
                    ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                    ->get();
            } else {
                return ItemTech::select('ItemTechId')
                    ->where('ClientId', $clientId)
                    ->whereNotIn('LifeCycleStatusId', $statuses)
                    ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                    ->get();
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

// find customer id from stripe
if (!function_exists('fetchStripeCustomer')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchStripeCustomer($clientId) {
        try {
            return Subscription::where('ClientId', $clientId)
                ->first()
                ->CustomerStripeId;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('cancelPendingContracts')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function cancelPendingContracts($clientId, $startDate, $endDate) {
        try {
            return Contract::where('ClientIdFrom', $clientId)
                ->whereIn('ContractStatusId', [Contract::PENDING])
                ->where(fn($q) => $q->where(
                    fn($q) => $q->where(
                        'StartDate',
                        '>=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)
                            ->toDateString()
                    )->where(
                        'EndDate',
                        '<=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $endDate)
                            ->toDateString()
                    )
                )->orWhere(
                    fn($q) => $q->where(
                        'StartDate',
                        '<=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)
                            ->toDateString()
                    )->where(
                        'EndDate',
                        '>=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $endDate)
                            ->toDateString()
                    )
                )->orWhere(
                    fn($q) => $q->where(
                        'StartDate',
                        '<=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)
                            ->toDateString()
                    )->where(
                        'EndDate',
                        '>=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)
                            ->toDateString()
                    )->where(
                        'EndDate',
                        '<=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $endDate)
                            ->toDateString()
                    )
                )->orWhere(
                    fn($q) => $q->where(
                        'StartDate',
                        '>=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)
                            ->toDateString()
                    )->where(
                        'StartDate',
                        '<=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $endDate)
                            ->toDateString()
                    )->where(
                        'EndDate',
                        '>=',
                        Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $endDate)
                            ->toDateString()
                    )
                ))->pluck('ContractId')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); // NOSONAR
        }
    }
}

if (!function_exists('getSorting')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getSorting($parameters, $columnName, $orderBy) {
        // Default Sorting Column:-
        $data['Column'] = $columnName;
        $data['Value'] = $orderBy;

        if (!isset($parameters) || !is_array($parameters)) {
            return $data;
        }

        foreach ($parameters as $key => $value) {
            if ($value !== 'asc' && $value !== 'desc') {
                continue;
            }

            $data['Column'] = $key;
            $data['Value'] = $value;
            break;
        }

        return $data;
    }
}

if (!function_exists('industry')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function industry($companyId) {
        try {
            return DB::table('CompanyIndustry as ci')->where('CompanyId', $companyId)
                ->leftJoin('Industry as in', 'in.IndustryId', '=', 'ci.IndustryId')
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('fetchUsersByClient')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchUsersByClient($clientId) {
        try {
            return UserClientLink::join('UserRoleLink as url', 'url.UserId', '=', 'UserClientLink.UserId')
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->where('UserClientLink.ClientId', $clientId)
                ->whereIn('url.RoleId', [
                    UserRole::SUPPLIERADMIN,
                    UserRole::SUPPLIERSUBSCRIBER,
                    UserRole::SUPPORTADMIN,
                    UserRole::SUPPORTSUBSCRIBER,
                    UserRole::MANUADMIN,
                    UserRole::MANUSUBSCRIBER,
                    UserRole::ENDUSERSUBSCRIBER,
                    UserRole::ADMIN,
                ])
                ->where('u.UserStatus', ACTIVE)
                ->pluck('url.UserId')
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('fetchContractPartnerClient')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchContractPartnerClient($contractId, $clientId) {
        try {
            return Contract::where('ContractId', $contractId)
                ->selectRaw(
                    '(CASE
                        WHEN ClientIdFrom = ? THEN ClientIdTo
                        WHEN ClientIdTo = ? THEN ClientIdFrom
                    END) as ClientId',
                    [$clientId, $clientId]
                )
                ->first()->ClientId;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('checkLocationExists')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkLocationExists($clientId, $locationName, $locationTypeId) {
        try {
            // Get all user IDs associated with the current user client ID
            $userIds = DB::table("UserClientLink")
                ->where(['ClientId' => $clientId, 'DeletedAt' => null])
                ->pluck('UserId')
                ->all();

            // Get all locations except the current location being edited
            $locationIds = DB::table("LocationType")
                ->where('LocationTypeName', $locationName)
                ->when(
                    $locationTypeId,
                    fn($q) =>
                    $q->where('LocationTypeId', '<>', $locationTypeId)
                )
                ->where('LocationTypeStatus' , '<>' ,LocationModel::DELETED)
                ->pluck('LocationTypeId')
                ->toArray();
            // If location exists, then validation fails
            return DB::table("AddressBook")
                ->whereIn('LocationTypeId', $locationIds)
                ->whereIn('UserId', $userIds)
                ->exists();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('checkItemSharedInContract')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkItemSharedInContract($itemTechId, $typeId) {
        try {
            return DB::table('ContractItemTech')
                ->where('ItemTechId', $itemTechId)
                ->join('Contract as c', 'c.ContractId', '=', 'ContractItemTech.ContractId')
                ->whereNotIn('c.ContractStatusId', [Contract::INACTIVE, Contract::DECLINED])
                ->where('CompanyIdFrom', auth('api')->user()->userClientLink->CompanyId)
                ->where('ContractTypeId', $typeId)
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('displayValuesIn')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function displayValuesIn($value, $digits) {
        try {
            if ($value) {
                return round($value / $digits, 3);
            }
            return '0';
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('getRoleName')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getRoleName($data) {
        try {
            switch ($data) {
                case 1:
                    $res = "End User";
                    break ;
                case 2:
                    $res = "Manufacturer";
                    break ;
                case 3:
                    $res = "Supplier";
                    break ;
                case 4:
                    $res = "Support Partner";
                    break ;
                default:
                    $res = null;
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('getAithenticLogo')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getAithenticLogo() {
        try {
            return asset('images/email-logo.png');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('displayValuesIn')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function displayValuesIn($value, $digits) {
        try {
            if ($value) {
                return round($value / $digits, 3);
            }
            return '0';
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('getPercentage')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getPercentage($value, $total) {
        try {
            $total = (float)$total;
            $value = (float)$value;
            if ($value && $total) {
                return round(($value / $total) * 100, 2) . '%';
            }
            return '0';
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * get current logged in company domains
 * @return array
 */
if (!function_exists('getCompanyDomains')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getCompanyDomains(): array {
        $companyId = auth('api')->user()->userClientLink
            ->userClient->companyClientLink->CompanyId;

        return CompanyDomain::where('CompanyId', $companyId)
            ->where('CompanyDomainStatus', '<>', User::DELETED)
            ->pluck('CompanyDomainName')
            ->toArray();
    }
}

/**
 * check if given value exists in array values
 * @param string $domain
 * @param string $email
 * @return bool
 */
if (!function_exists('checkDomainBlacklisted')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkDomainBlacklisted(string $domain, string $email) {
        $match = false;
        foreach (getSuffix()->suffix as $suffix) {
            if (str_ends_with($domain, $suffix)) {
                $match = true;
            }
        }

        $cleanDomain = str_replace(
            ['www.', HTTP, HTTPS, HTTPS_WWW, HTTP_WWW],
            '',
            $domain
        );

        if (in_array($cleanDomain, getDomains()->domains)) {
            $msg = __('message.email_valid_domain', ['email' => $email]);
            return [false, $msg];
        }

        if (!$match) {
            $msg = __('message.email_valid_domain', ['email' => $email]);
        }

        return [$match, isset($msg) ? $msg : null];
    }
}

/**
 * get all public domains
 */
if (!function_exists('getDomains')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getDomains() {
        $json = Storage::disk('s3')
            ->get('/data/domains.json');
        return json_decode($json);
    }
}

/**
 * get all suffix list
 */
if (!function_exists('getSuffix')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getSuffix() {
        $json = Storage::disk('s3')
            ->get('/data/suffixlist.json');
        return json_decode($json);
    }
}

/**
 * get all deleted messages list
 */
if (!function_exists('deletedMessages')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function deletedMessages($userId) {
        return DB::table('ClientMessagePublic')->where(
            [
                'InboxOrSent' => 'Sent',
                'IsDeleted' => ClientMessage::DELETED,
                'UserId' => $userId
            ]
        )->pluck('ClientMessageLinkId')
            ->toArray();
    }
}

/**
 * find all team members of a client
 */
if (!function_exists('findTeamMembers')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function findTeamMembers($clientId, $excludeUserId = null, $status = null) {
        return UserClientLink::where('ClientId', $clientId)
            ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
            ->where('u.UserStatus', '<>', User::DELETED)
            ->when($status, fn($q) => $q->where('u.UserStatus', ACTIVE))
            ->where('u.UserId', '<>', $excludeUserId)
            ->distinct()
            ->pluck('u.UserId')
            ->toArray();
    }
}

/**
 * find all partners of a client
 */
if (!function_exists('findPartners')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function findPartners($clientId) {
        return Partner::where('ClientId', $clientId)
            ->where('Status', '<>', Partner::DELETED)
            ->select('CompanyId', 'RoleId')
            ->distinct()
            ->get();
    }
}

/**
 * Find all contract of a client
 */
if (!function_exists('getContractIds')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getContractIds($itemTechId, $isAssignPartner = null) {
        try {
            $manufactureContract = [];
            $sPartnerContract = [];
            $supplierContract = [];

            $itemTech = ItemTech::find($itemTechId);
            $locationTypeId = AddressBook::find($itemTech->AddressBookId)->LocationTypeId;
            $contractLocationIds = DB::table('ContractLocation')
                ->where('LocationTypeId', $locationTypeId)
                ->pluck('ContractId')
                ->toArray();

            if ($isAssignPartner == null) {
                $contractBrandIds    = DB::table('ContractBrand')
                    ->where('BrandId', $itemTech->BrandId)
                    ->pluck('ContractId')
                    ->toArray();

                $brand = CompanyBrand::where('BrandId', $itemTech->BrandId)->first();

                if (!$brand) {
                    throw new \Exception(__('message.no_company_brand')); //NOSONAR
                }

                $manufacturerId = $brand->CompanyId;
                $contractIds = array_intersect($contractLocationIds, $contractBrandIds);

                $manufactureContract = Contract::where([
                    'ContractTypeId' => Contract::MANUFACTURER,
                    'CompanyIdTo' => $manufacturerId
                ])
                    ->whereIn('ContractId', $contractIds)
                    ->pluck('ContractId')
                    ->toArray();
            }

            $sPartnerContract = Contract::where([
                'ContractTypeId' => Contract::SUPPORT,
                'CompanyIdTo' => $itemTech->SupportPartnerId
            ])
                ->whereIn('ContractId', $contractLocationIds)
                ->pluck('ContractId')
                ->toArray();

            $supplierContract = Contract::where([
                'ContractTypeId' => Contract::SUPPLIER,
                'CompanyIdTo' => $itemTech->SupplierId
            ])
                ->whereIn('ContractId', $contractLocationIds)
                ->pluck('ContractId')
                ->toArray();

            return array_merge($supplierContract, $sPartnerContract, $manufactureContract);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * check alerts and notification permission for a user
 */
if (!function_exists('checkAlertsPermission')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkAlertsPermission($userId, $alertType) {
        $userRole = UserRoleLink::where('UserId', $userId)->value('RoleId');

        $userPermissionRoles = Module::leftjoin('ModulePermission as mp', function ($join) use ($alertType) {
            $join->on('Module.ModuleId', '=', 'mp.ModuleId')
                ->where('mp.PermissionName', '=', $alertType);
        })
            ->leftjoin('ClientUserModulePermission as cump', function ($join) {
                $join->on('mp.ModulePermissionId', '=', 'cump.ModulePermissionId')
                    ->where('cump.Access', ClientUserModulePermission::ACTION);
            })
            ->where('Module.ModuleName', Module::ALERT_AND_NOTIFICATIONS)
            ->pluck('cump.UserRoleId')
            ->toArray();

        return in_array($userRole, $userPermissionRoles);
    }
}

/**
 * check if user subscribed to plan is valid in our DB or user is subscribed to Old plan which is no longer valid
 */
if (!function_exists('findPlanSlots')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function findPlanSlots($planId) {
        return PlanSlot::where('MonthPriceId', $planId)
            ->orWhere('YearPriceId', $planId)
            ->first();
    }
}

/**
 * find only subscriber of every client role
 */
if (!function_exists('findOnlySubscriberForEveryClientRole')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function findOnlySubscriberForEveryClientRole($clientId) {
        return DB::table('UserClientLink as ucl')
            ->join('User as us', 'us.UserId', '=', 'ucl.UserId')
            ->join('UserRoleLink as url', 'us.UserId', '=', 'url.UserId')
            ->where('ucl.ClientId', $clientId)
            ->whereIn('RoleId', [
                UserRole::SUPPLIERSUBSCRIBER,
                UserRole::ENDUSERSUBSCRIBER,
                UserRole::SUPPORTSUBSCRIBER,
                UserRole::MANUSUBSCRIBER
            ])
            ->whereNull('ucl.DeletedAt')
            ->first();
    }
}

/**
 *
 */
if (!function_exists('createToken')) {
    //this is to create token for testing purpose not for production
    /**
     * @SuppressWarnings("php:S2007")
     */
    function createtoken() {
        return (new \Stripe\StripeClient(config('app.STRIPE_SECRET')))->tokens->create([
            'card' => [
                'number' => '4242424242424242',
                'exp_month' => 3,
                'exp_year' => 2024,
                'cvc' => '314',
            ],
        ]);
    }
}

if (!function_exists('generateClientFolderName')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateClientFolderName($clientId = null) {
        if ($clientId) {
            $companyId = Company::where('ClientId', $clientId)->value('CompanyId');
        } else {
            $userDetails = auth('api')->user()->userClientLink;
            $clientId = $userDetails->ClientId;
            $companyId = $userDetails->CompanyId;
        }
        // Folder Name = companyId-clientId
        return "{$companyId}-{$clientId}/";
    }
}

if (!function_exists('fetchEventBridgeScheduler')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchEventBridgeScheduler($groupName, $name) {
        $schedulerClient = new SchedulerClient([
            'credentials' => [
                'key' => config('filesystems.disks.aws-event-bridge-scheduler.key'),
                'secret' => config('filesystems.disks.aws-event-bridge-scheduler.secret')
            ],
            'version' => config('filesystems.disks.aws-event-bridge-scheduler.version'),
            'region' => config('filesystems.disks.aws-event-bridge-scheduler.region')
        ]);
        return $schedulerClient->getSchedule(['GroupName' => $groupName, 'Name' => $name]);
    }
}

/***** Domain/Suffix File *****/
if (!function_exists('updateBlockedUnblockedDomain')) {
    /**
     * @SuppressWarnings("php:S2007","php:S134")
     */
    function updateBlockedUnblockedDomain($domainName) {
        try {
            $fileName = ['domains', 'suffixlist'];
            foreach ($fileName as $file) {
                $s3File = '/data/' . $file . '.json';
                // Define the path to the JSON files
                $jsonContents = Storage::disk('s3')->get($s3File);

                // Decode the JSON contents into an associative array
                // $jsonContents = file_get_contents($filePath);
                $data = json_decode($jsonContents, true);

                // Check if the domain found or not
                if ($file == 'domains') {
                    // Search for the domain name in the domains file
                    $key = array_search($domainName, $data['domains']);
                    if ($key !== false) {
                        unset($data['domains'][$key]);
                        // Re-index the 'domains' array to maintain sequential keys && $key !== false
                        $data['domains'] = array_values($data['domains']);
                    }
                } else {
                    // Get suffix from domain
                    $pattern = '/\.([^\.]+)$/';
                    preg_match($pattern, $domainName, $matches);
                    // Search for the suffix in the suffix list file
                    $key = array_search($matches[0], $data['suffix']);
                    if ($key === false) {
                        $data['suffix'][] = $matches[0];
                    }
                }

                // Encode the modified data back to JSON
                $jsonData = json_encode($data, JSON_PRETTY_PRINT);
                // Clear the existing content of the file
                // file_put_contents($filePath, '');
                // Write the updated JSON data back to the file with file locking
                Storage::disk('s3')->put($s3File, $jsonData, 'public');
            }
            return true;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('fetchSecretManager')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchSecretManager($secretName) {
        $client = new SecretsManagerClient([
            'credentials' => [
                'key' => config('app.event_manager_key'),
                'secret' => config('app.event_manager_secret')
            ],
            'version' => config('app.event_manager_version'),
            'region' => config('app.event_manager_region')
        ]);

        return json_decode($client->getSecretValue([
            'SecretId' => $secretName
        ])->toArray()['SecretString']);
    }
}


/**
 * This function is used to generate config file used in windows agent
 */
if (!function_exists('generateConfigFile')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateConfigFile($parentFolder, $defaultFolder, $tagPlaceholder, $clientId, $userId) {
        $randomChar = '0123456789abcdefghijklmnopqrstuvwxyz0123456789';
        $tagValue = $clientId . "-" . $userId;
        $encryptedTagValue = '';

        for ($i = 0; $i < strlen($tagValue); $i++) {
            $encryptedTagValue .= $tagValue[$i] .
                $randomChar[random_int(0, strlen($randomChar) - 1)];
        }

        $configFileLocalPath = $parentFolder . Carbon::now()->timestamp . '.cfg';
        $configFileAwsPath = Storage::disk(S3_PRIVATE_BUCKET)->temporaryUrl(
            $parentFolder . $defaultFolder . 'aithentic.cfg',
            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
        );

        $configFileContent = file_get_contents($configFileAwsPath);
        $configFileContent = str_replace(
            [$tagPlaceholder],
            [$encryptedTagValue],
            $configFileContent
        );

        file_put_contents($configFileLocalPath, $configFileContent);

        return (object) [
            'content' => $configFileContent,
            'localPath' => $configFileLocalPath
        ];
    }
}

/**
 * This function is upload the config file on s3 bucket
 */
if (!function_exists('uploadToPublicS3Bucket')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function uploadToPublicS3Bucket($clientId, $configFileLocalPath) {
        $basePath = TagClientLink::AAD_FILES_DIRECTORY_S3_BASE_PATH;
        Storage::disk(S3_PUBLIC_BUCKET)->put(
            $basePath . 'config/' . $clientId . '/aithentic.cfg',
            file_get_contents($configFileLocalPath)
        );
    }
}

if (!function_exists('cleanString')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function cleanString($inputString) {
        // Remove characters within brackets
        $cleanedString = preg_replace(
            TEXT_IN_PARENTHESES_PATTERN,
            '',
            $inputString
        );

        // Remove special characters using regular expression
        $cleanedString = preg_replace(
            SPECIAL_CHARACTERS_REGEX,
            '',
            $cleanedString
        );

        // Remove "220GHz"
        $cleanedString = str_replace('220GHz', '', $cleanedString);

        // Remove extra spaces
        $cleanedString = preg_replace(SPACES_REGEX, ' ', $cleanedString);

        return $cleanedString;
    }
}

/**
 * Function to check if the IP subnet is valid or not
 */
if (!function_exists('checkIPSubnet')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkIPSubnet($ipSubnets) {
        $res = true;

        foreach ($ipSubnets as $ipSubnet) {
            if (preg_match(IPSUBNET_REGEX, $ipSubnet)) {
                if(!checkInternalIPSubnet($ipSubnet)){
                    $res = false;
                }
            } else {
                $res = false;
            }
        }
        return $res;
    }
}
if (!function_exists('checkInternalIPSubnet')) {
    /**
     * Checks if the IP subnet is an internal network range.
     *
     * Valid internal ranges:
     * - 10.x.x.x/8-32
     * - 172.16.x.x/16-32 to 172.32.x.x/16-32
     * - 192.168.x.x/16-32
     * @SuppressWarnings("php:S2007")
     */
    function checkInternalIPSubnet($ipSubnet) {
        $res = false;
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)\.(\d+)\/(\d+)$/', $ipSubnet, $matches)) {
            [$firstOctet, $secondOctet, $lastOctet, $cidr] = [
                (int)$matches[1], (int)$matches[2], (int)$matches[4], (int)$matches[5]
            ];
            $is10Range = ($firstOctet === 10 && $cidr >= 8 && $cidr <= 32);
            $is172Range = (
                $firstOctet === 172 &&
                in_array($secondOctet, range(16, 32), true) &&
                in_array($cidr, range(16, 32), true)
            );
            $is192Range = ($firstOctet === 192 && $secondOctet === 168 && $cidr >= 16 && $cidr <= 32);
            if (!($is10Range || $is172Range || $is192Range)) {
                $res = false;
            } elseif ($cidr <= 24) {
                $res = $lastOctet == 0;
            } else {
                $res = true;
            }
        }
        return $res;
    }
}
/**
 * Function to get Asset Discovery Automation user
 */
if (!function_exists('getAutomationUserDetails')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getAutomationUserDetails() {
        // ! Don't change the connection or remove the connection
      return DB::connection('mysql')->table('User')->where('Email', 'smartassetcreation@aithentic.com')
              ->select(
                  'UserId',
                  'FirstName',
                  'LastName',
                  'Email',
                  'EmployeeId'
              )->first();
    }
}

if (!function_exists('numberToShortString')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function numberToShortString($number) {
        if ($number >= 1000) {
            $suffix = ["", "K", "M", "B", "T"];
            $scale = floor(log10($number) / 3);
            return sprintf(
                "%.1f%s",
                $number / pow(1000, $scale),
                $suffix[$scale]
            );
        }

        // Check if there are non-zero digits after the decimal point
        if (preg_match('/\.(\d*[1-9])0*$/', $number)) {
            // If there are, round the number
            return round($number, 2);
        } else {
            // Otherwise, return the number as is
            return $number;
        }
    }
}

if (!function_exists('getQuarterStartDate')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getQuarterStartDate($date) {
        $month = $date->month;
        $isLeapYear = isLeapYear($date->year);
        if (in_array($month, [1, 3, 8, 9, 10])) {
            $date = $date->copy()->subQuarters()->addDay();
        } elseif (in_array($month, [4, 6, 11])) {
            $date = $date->copy()->subQuarters()->addDays(2);
        } elseif (in_array($month, [7, 12])) {
            $date = $date->copy()->subQuarters();
        } elseif ($month == 5 && $isLeapYear) {
            $date = $date->copy()->subQuarters()->subDays(1);
        } elseif ($month == 5 && !$isLeapYear) {
            $date = $date->copy()->subQuarters()->subDays(2);
        } elseif ($month == 2 && $isLeapYear) {
            $date = $date->copy()->subQuarters()->addDays(2);
        } elseif ($month == 2 && !$isLeapYear) {
            $date = $date->copy()->subQuarters()->addDays(3);
        } else {
            return $date;
        }
        return $date;
    }
}

if (!function_exists('isLeapYear')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function isLeapYear($year) {
        return $year % 4 === 0 &&
            ($year % 100 !== 0 || $year % 400 === 0);
    }
}

/**
 * Function to retrieve BrandProductId
 */
if (!function_exists('retrieveBrandProduct')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function retrieveBrandProduct($productId, $brandId) {
        return BrandProductMaster::where([
            'ProductId' => $productId,
            'BrandId' => $brandId
        ])->first();
    }
}

/**
 * Function to inserting connection data into SipIntegrationClient table
 */
if (!function_exists('insertConnectionData')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function insertConnectionData($clientId, $brandProducts, $clientLink) {
        try {
            $insertData = [];
            $res = [];
            foreach ($brandProducts as $product) {
                $insertData = [
                    'ClientId' => $clientId,
                    'BrandProductId' => $product['BrandProductId'],
                    'ProductTenantName' => $clientLink->userClient
                        ->companyClientLink
                        ->Company
                        ->CompanyName,
                    'Status' => ACTIVE,
                    'ProductTenantId' => '',
                    'OnDemandSchedule' => $clientId . '_' . $product['BrandProductId'] . '_od',
                    'ScheduleName' => $clientId . '_' . $product['BrandProductId'],
                    'CreatedAt' => now('UTC'),
                    'CreatedBy' => null,
                    'ModifiedBy' => null,
                    'ModifiedAt' => now('UTC')
                ];
                $data = SipIntegrationClient::create($insertData);
                $res[] = $data;
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

if (!function_exists('getLoggedInUserDetails')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getLoggedInUserDetails() {
        try {
            $auth = auth('api')->user();
            $userClientLink = $auth->userClientLink;
            return (object)[
                "UserId" => $auth->UserId,
                "ClientId" => $userClientLink->ClientId,
                "CompanyId" => $userClientLink->CompanyId
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
/**
 * Function to check Contract Start Date should not be greater than Contract End Date
 */
if (!function_exists('validateContractDate')) {
    /**
     * @SuppressWarnings("php:S2007","php:S134")
     */
    function validateContractDate($startDate, $endDate, $format) {
        try {
            if ($startDate != null && $endDate != null) {
                $error = false;
                if (checkCleanAndValidateDate($startDate)) {
                    $error = true;
                }
                if (checkCleanAndValidateDate($endDate)) {
                    $error = true;
                }

                if (!$error) {
                    $format = ($format == 'MM/DD/YYYY') ? 'm/d/Y' : 'd/m/Y';
                    $startDate = Carbon::createFromFormat($format, $startDate);
                    $endDate = Carbon::createFromFormat($format, $endDate);
                    if ($startDate->greaterThanOrEqualTo($endDate)) {
                        return 'Please review the Contract start & end date.';
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
/**
 * Function to check only valid date
 */
if (!function_exists('checkCleanAndValidateDate')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkCleanAndValidateDate($date) {
        $cleanedDate = preg_replace('/[^0-9\/-]/', '', $date);
        if (!preg_match('/^\d{1,2}[\/-]\d{1,2}[\/-]\d{4}$/', $cleanedDate)) {
            return true;
        }
        return false;
    }
}
/**
 * Function to get DateFormat According to User
 */
if (!function_exists('getDateFormat')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getDateFormat() {
        try {
            $dateFormatId = auth('api')->user()->DateFormatId;
            return DateFormat::find($dateFormatId)->value('Format');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * fetch payment period data based on techtype, costtype, paymenttype
 */
if (!function_exists('fetchPaymentPeriodAccCostTypePaymentType')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchPaymentPeriodAccCostTypePaymentType($techTypesId, $costTypeId, $paymentTypeId) {
        try {
            return DB::table(TECHTYPECOSTTYPELINK_ALIAS)
                ->join('CostTypePaymentTypeLink as a2', 'ttctl.CostTypeId', 'a2.CostTypeId')
                ->join('PaymentTypePaymentPeriodLink as a3', 'a2.PaymentTypeId', 'a3.PaymentTypeId')
                ->join('PaymentPeriod as a4', 'a4.PaymentPeriodId', 'a3.PaymentPeriodId')
                ->where('ttctl.TechTypesId', $techTypesId)
                ->where('a2.CostTypeId', $costTypeId)
                ->where('a3.PaymentTypeId', $paymentTypeId)
                ->where('ttctl.Status', ACTIVE)
                ->where('a2.Status', ACTIVE)
                ->where('a3.Status', ACTIVE)
                ->where('a4.Status', ACTIVE)
                ->pluck('a4.PaymentPeriodName')
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * fetch payment type data based on cost type and tech type
 */
if (!function_exists('fetchPaymentTypeAccCostType')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchPaymentTypeAccCostType($techTypesId, $costTypeId) {
        try {
            return DB::table(TECHTYPECOSTTYPELINK_ALIAS)
                ->join('CostTypePaymentTypeLink as a2', 'ttctl.CostTypeId', 'a2.CostTypeId')
                ->join('PaymentType as a3', 'a3.PaymentTypeId', 'a2.PaymentTypeId')
                ->where('a2.CostTypeId', $costTypeId)
                ->where('ttctl.TechTypesId', $techTypesId)
                ->where('ttctl.Status', ACTIVE)
                ->where('a2.Status', ACTIVE)
                ->where('a3.Status', ACTIVE)
                ->pluck('a3.PaymentTypeId', 'a3.PaymentTypeName')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * Function to check user is authorized or not for sip api's
 */
if (!function_exists('checkRequestAuthorized')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkRequestAuthorized($requestSecretKey) {
        try {
            // Retrieve the secret key from the environment
            $secretKey = config('app.secret_key');

            // Check if the secret key is present in the request
            // and matches the stored secret key
            if ($requestSecretKey && $requestSecretKey === $secretKey) {
                return true;
            }

            // If the secret key is not present or doesn't match, return false
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * Function to check BudgetPaymentValue and LastActualPaymentValue for bulk import and edit
 */
if (!function_exists('checkPaymentAttr')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function checkPaymentAttr($attribute, $message) {
        try {
            $error = [];
            if (isset($attribute) && $attribute) {
                if (!is_numeric($attribute)) {
                    $error['invalidErr'] = $message;
                } else {
                    $error = array_merge(
                        $error,
                        checkValueLength($attribute, $message)
                    );
                }
            }
            return array_filter($error);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
     /**
     * @SuppressWarnings("php:S2007")
     */
    function checkValueLength($value, $message) {
        $errors = [];
        $value = (string)$value;
        $decimalPosition = strpos($value, '.');
        $length = $decimalPosition ? 12 : 10;
        // Check if there's a trailing decimal point without digits
        if ($decimalPosition && strlen(substr($value, $decimalPosition + 1)) === 0) {
            $errors['invalidErr'] = $message;
        }
        // Remove decimal point for length check
        $value = str_replace('.', '', $value);
        // Check if the length exceeds the allowed limit
        if (strlen($value) > $length) {
            $errors['invalidlengthErr'] = __('message.length_should_not_be_more_then', [
                'name' => $message,
                'value' => $length
            ]);
        }
        return $errors;
    }
}

/**
 * Function to check MACADDRESS is valid or not
 */
if (!function_exists('macAddressFilter')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function macAddressFilter($column) {
        return function ($query) use ($column) {
            $query->whereRaw("
                ($column REGEXP '" . MAC_ADDRESS_REGEX . "' AND
                NOT $column REGEXP '" . MAC_ADDRESS_SAME_OCTETS_REGEX . "')
            ");
        };
    }
}

/**
 * Function to check user is authorized or not for sip api's
 */
if (!function_exists('fetchNonActiveLifeCycleStatusIds')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchNonActiveLifeCycleStatusIds() {
        try {
            return DB::table('LifeCycleStatus')->whereIn(
                'LifeCycleStatusName',
                [
                    ItemTech::CANCELLEDNAME,
                    ItemTech::NOTREQUIRED,
                    ItemTech::DISPOSEDNAME
                ]
            )->pluck('LifeCycleStatusId')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

/**
 * Function to get cost type data based on tech type
 */
if (!function_exists('getCostType')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getCostType($techTypesId) {
        return DB::table('TechTypeCostTypeLink as ttcl')
            ->join('CostType as ct', 'ct.CostTypeId', '=', 'ttcl.CostTypeId')
            ->where('TechTypesId', $techTypesId)->first();
    }
}

/**
 * Function to get Payment type data based on cost type
 */
if (!function_exists('getPaymentType')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getPaymentType($costTypeId) {
        return DB::table('CostTypePaymentTypeLink as ctptl')
            ->join('PaymentType as pt', 'pt.PaymentTypeId', '=', 'ctptl.PaymentTypeId')
            ->where('CostTypeId', $costTypeId)->first();
    }
}

/**
 * Function to get cost type data based on tech type
 */
if (!function_exists('getPaymentPeriod')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getPaymentPeriod($paymentTypeId) {
        return DB::table('PaymentTypePaymentPeriodLink as pttl')
            ->join('PaymentPeriod as pt', 'pt.PaymentPeriodId', '=', 'pttl.PaymentPeriodId')
            ->where('PaymentTypeId', $paymentTypeId)->first();
    }
}

/**
 * Function to generate errors for validation
 */
if (!function_exists('generateErrors')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateErrors($errors)
    {
        $err = [];

        // Mapping error keys to their corresponding message keys
        $errorMapping = [
            'requiredFields' => 'message.combined_required_field_validation',
            'duplicateErr' => 'message.already_exists',
            'invalidErr' => 'message.is_invalid',
            'inactiveErr' => 'message.is_inactive',
            'deletedErr' => 'message.is_deleted',
            'missingErr' => 'message.is_missing',
            'notExistErr' => 'message.not_exists',
        ];

        // General error handling
        foreach ($errorMapping as $errorKey => $messageKey) {
            if (!empty($errors[$errorKey])) {
                $err[] = __(
                    $messageKey,
                    ['name' => implode(', ', $errors[$errorKey])]
                );
                unset($errors[$errorKey]);
            }
        }

        // Special handling for state and city errors
        $specialErrors = [
            'cannotInsertStateWithoutErr' => 'message.cannot_insert_without',
            'cannotInsertCityWithoutErr' => 'message.cannot_insert_without',
            'notMoreThanErr' => 'message.should_not_be_more_than_characters',
            "valueMustBeErr" => 'message.value_must_be',
        ];

        foreach ($specialErrors as $errorKey => $messageKey) {
            if (!empty($errors[$errorKey])) {
                $dynamicValues = [];

                foreach ($errors[$errorKey] as $key => $value) {
                    // Store the key-value pair in the $dynamicValues array
                    $dynamicValues[$key] = implode(', ', $value);
                }
                // Add the translated error message with dynamic values
                $err[] = __(
                    $messageKey,
                    $dynamicValues
                );

                unset($errors[$errorKey]);
            }
        }

        // Add remaining keys directly to $err
        foreach ($errors as $key => $value) {
            if (is_array($value)) {
                $err[] = implode(', ', $value);
            } else {
                $err[] = $value;
            }
        }

        return $err;
    }
}

/**
 * Function to generate errors for validation
 */
if (!function_exists('generateWarnings')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateWarnings($warningData) {
        $warnings = [];

        if (!empty($warningData['requiredWarnings'])) {
            $warnings[] = __('message.warnings_field_validation', [
                'name' => implode(', ', $warningData['requiredWarnings'])
            ]);
        }

        //Shareable Warning for Product Bulk Upload
        if (!empty($warningData['shareableWarning'])) {
            $warnings[] = __('message.' . $warningData['shareableWarning']);
        }

        return $warnings;
    }
}


/**
 * This function is used to generate config file used in Windows/macOS agent
 */
if (!function_exists('generateConfigFileV7')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateConfigFileV7(
        $parentFolder,
        $defaultFolder,
        $tagPlaceholder,
        $clientId,
        $userId,
        $envIndex = null
    ) {
        $randomChar = '0123456789abcdefghijklmnopqrstuvwxyz0123456789';
        $tagValue = $clientId . "-" . $userId;
        $encryptedTagValue = '';

        for ($i = 0; $i < strlen($tagValue); $i++) {
            $encryptedTagValue .= $tagValue[$i] .
                $randomChar[random_int(0, strlen($randomChar) - 1)];
        }
        $encryptedTagValue = $encryptedTagValue . '-'. $envIndex;

        $configFileLocalPath = $parentFolder . Carbon::now()->timestamp . '.cfg';
        $configFileAwsPath = Storage::disk(S3_PRIVATE_BUCKET)->temporaryUrl(
            $parentFolder . $defaultFolder . 'aithentic.cfg',
            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
        );
        $configFileContent = file_get_contents($configFileAwsPath);
        $configFileContent = str_replace(
            [$tagPlaceholder],
            [$encryptedTagValue],
            $configFileContent
        );
        file_put_contents($configFileLocalPath, $configFileContent);
        return (object) [
            'content' => $configFileContent,
            'localPath' => $configFileLocalPath
        ];
    }
}

/**
 * This function is used to generate config file used in Windows/macOS agent
 */
if (!function_exists('generateConfigFileForAADInstaller')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function generateConfigFileForAADInstaller(
        $parentFolder,
        $defaultFolder,
        $tagPlaceholder,
        $clientId,
        $userId,
        $envIndex = null
    ) {
        $tagValue = $clientId . "-" . $userId;
        $encryptedTagValue = '';

        $encryptedTagValue = $tagValue . '-'. $envIndex;

        $configFileLocalPath = $parentFolder . Carbon::now()->timestamp . '.cfg';
        $configFileAwsPath = Storage::disk(S3_PRIVATE_BUCKET)->temporaryUrl(
            $parentFolder . $defaultFolder . 'aithentic.cfg',
            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
        );
        $configFileContent = file_get_contents($configFileAwsPath);
        $configFileContent = str_replace(
            [$tagPlaceholder],
            [$encryptedTagValue],
            $configFileContent
        );
        file_put_contents($configFileLocalPath, $configFileContent);
        return (object) [
            'content' => $configFileContent,
            'localPath' => $configFileLocalPath
        ];
    }
}

/**
 * Saves multiple Mac Addresses associated with a specific ItemTech
 * in the MacAddressItemTechLink table.
 */
if (!function_exists('insertMultipleMacAddress')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function insertMultipleMacAddress($clientId, $userId, $itemTechId, $hardwareId, $dataSourceId) {
        try {
            $macAddressIds = [];
            $macAddresses = DB::connection('mysql_ocs')->table('networks')
                ->where('HARDWARE_ID', $hardwareId)
                ->where('IPMASK', '<>', 'ffff:ffff:ffff:ffff::') //NOSONAR
                ->where('MACADDR', '<>', config('app.invalid_mac_address'))
                ->where(macAddressFilter('MACADDR'))
                ->pluck('MACADDR');

            foreach ($macAddresses as $value) {
                $macAddressIds[] = MacAddressModel::firstOrCreate(
                    ['MacAddress' => $value, 'Status' => ACTIVE],
                    [
                        'Type'       => 'Physical',
                        'Status'     => ACTIVE,
                        'CreatedBy'  => $userId,
                        'UpdatedBy'  => $userId
                    ]
                )->MacAddressId;
            }

            foreach ($macAddressIds as $macAddressId) {
                $id = MacAddressItemTechLink::firstOrCreate(
                    [
                        'MacAddressId' => $macAddressId,
                        'ItemTechId'   => $itemTechId,
                    ],
                    [
                        'Status'       => ACTIVE,
                        'ClientId'   => $clientId,
                        'CreatedBy'  => $userId,
                        'UpdatedBy'  => $userId
                    ]
                )->MacAddressItemTechLinkId;

                ItemTechMacSourceLink::updateOrCreate(
                    [
                        'DataSourceId'             => $dataSourceId,
                        'MacAddressItemTechLinkId' => $id
                    ],
                    [
                        'Status'    => ACTIVE,
                        'CreatedBy' => $userId,
                        'UpdatedBy' => $userId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}

// This function is used to save the logs related to the AAD
if (!function_exists('insertAADLogs')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function insertAADLogs($e, $message, $level) {
        $logChannel = Log::channel('aad_logs_channel');
        $logChannel->{$level}("{$message} :- {$e->getMessage()}");
    }
}

// This function is used to save the logs related to the AAD
if (!function_exists('fetchMultipleMacAddress')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function fetchMultipleMacAddress($itemTechId) {
        return DB::table('MacAddressItemTechLink as iML')
            ->join('MacAddress as ma', 'ma.MacAddressId', '=', 'iML.MacAddressId')
            ->where(function ($q) {
                $q->where('iML.Status', ACTIVE)
                    ->where('ma.Status', ACTIVE);
            })
            ->where('ItemTechId', $itemTechId)
            ->select('ma.MacAddress')
            ->get()
            ->toArray();
    }
}

if (!function_exists('getHelperFunctions')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getHelperFunctions() {
        return new CommonHelper();
    }
}
/**
 * preparing Headers for Excel Sheet.
 */
if (!function_exists('prepareHeaders')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function prepareHeaders($input)
    {
        return array_map(function ($key) {
            return preg_replace('/(?<!^)([A-Z][a-z])/', ' $1', $key);
        }, array_keys((array)$input));
    }
}

if (!function_exists('destroyCached')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function destroyCached($userId = null, $string = 'export_technology_all')
    {
        return Redis::del($string.'_'.$userId);
    }
}

if (!function_exists('determinePriority')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function determinePriority($total)
    {
        if ($total <= 100) {
            $res = 'p1';
        } elseif ($total <= 1000) {
            $res = 'p2';
        } elseif ($total <= 10000) {
            $res = 'p3';
        } else {
            $res = 'p4';
        }

        return $res;
    }
}

if (!function_exists('hasValue')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function hasValue($val)
    {
        return isset($val) && $val;
    }
}

/**
 * This function is used to upload data to S3 bucket
 */
if (!function_exists('uploadObjectToS3')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function uploadObjectToS3($sourcePath, $sourceData, $bucketName = S3_PRIVATE_BUCKET) {
        return Storage::disk($bucketName)->put(
            $sourcePath,
            $sourceData
        );
    }
}

/**
 * This function is used to get data from S3 bucket
 */
if (!function_exists('getObjectURLFromS3')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getObjectURLFromS3($sourcePath, $bucketName = S3_PRIVATE_BUCKET, $expireTime = null) {
        if (!$expireTime) {
            $expireTime = now()->addMinutes(S3_EXPORT_FILE_EXP_TIME);
        }
        return Storage::disk($bucketName)->temporaryUrl(
            $sourcePath,
            $expireTime
        );
    }
}

if (!function_exists('updateDailyLogs')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function updateDailyLogs($message, $logChannel = 'app_logs') {
        Log::channel($logChannel)->error($message);
    }
}

if (!function_exists('getUTCTimestamp')) {
    /**
     * @SuppressWarnings("php:S2007")
     */
    function getUTCTimestamp() {
        return now('UTC')->toDateTimeString();
    }
}

<?php

namespace App\Models\User;

use App\Models\Clients\Client;
use App\Models\Company\CompanyContact;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\TimeZone;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable implements JWTSubject
{
    use Notifiable, HasFactory;

    protected $table = 'User';
    protected $primaryKey = 'UserId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const PAGE_COUNT_10 = 10;
    const TEAM_MEMBER = 2;
    const ALL = "All";
    const ACTIVE = "Active";
    const INACTIVE = "Inactive";
    const INVITED = "Invited";
    const CANCELLED = "Cancelled";
    const SUSPEND = "Suspend";
    const ACCOUNTEXPIRED = 1;
    const UNEXPIRED = 0;
    const EXPIRED = 1;
    const REGISTEREXPIRED = 2;
    const PARTNERREGISTEREXPIRED = 4;
    const CLICKED = 3;
    const PARTNERTYPE = 'Partner';
    const EMAILENABLED = 1;
    const PHONEENABLED = 1;
    const MFA_ENABLED = 1;
    const PHONEDISABLED = 0;
    const EMAILDISABLED = 0;
    const MFA_DISABLED = 0;
    const WRONG_EMAIL = 'Wrong Email';
    const WRONG_PASSWORD = 'Wrong Password';
    const INVALID_CREDENTIALS = 'Invalid Credentials';
    const DELETED = 'Deleted';
    const CAN_NOT_DELETED = 'Can not delete';
    const SCHEDULER_EMAIL ='scheduler@aithentic.com';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'FirstName',
        'LastName',
        'CountryCode',
        'Email',
        'Password',
        'MobileNo',
        'UserStatus',
        'Position',
        'ProfilePic',
        'CountryIso',
        'ClientDeptLinkId',
        'LocationTypeId',
        'EmployeeId',
        'DateFormatId',
        'CurrencyId',
        'LanguageId',
        'TimeZoneId',
        'LastLogin',
        'UserType',
        'LinkExpire',
        'LinkDate'
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'Password',
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    protected $keycloakAttributes = [
        'email' => 'Email',
        // Add more mappings as needed
    ];

    /**
     * @var int
     */
    protected $clientId;

    /**
     * @var array
     */
    protected $appends = [
        'timezone',
        'companytimezone',
        'tzapplied'
    ];

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier() {
        return $this->getKey();
    }

    /**
     * Create a new factory instance for the model.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    protected static function newFactory() {
        return new UserFactory();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims() {
        return [];
    }

    public function getAuthPassword() {
        return $this->Password;
    }

    public static function updatepassword($email, $password) {
        return User::where('Email', $email)
            ->update(['Password' => Hash::make($password)]);
    }

    public function getdata() {
        return $this->hasOne(Client::class);
    }

    public function userOtp() {
        return $this->hasOne(
            'App\Models\User\UserOtp',
            'UserId',
            'UserOtpId'
        );
    }

    public function role() {
        return $this->hasOne(
            'App\Models\User\UserRoleLink',
            'UserId',
            'UserId'
        );
    }

    public function department() {
        return $this->hasOne(
            'App\Models\ClientDeptLink',
            'ClientDeptLinkId',
            'ClientDeptLinkId'
        );
    }

    public function location() {
        return $this->hasOne(
            'App\Models\LocationType',
            'LocationTypeId',
            'LocationTypeId'
        );
    }

    public function status() {
        return $this->hasOne(
            'App\Models\StatusList',
            'StatusListId',
            'StatusListId'
        );
    }

    public function userClientLink() {
        return $this->hasOne(
            'App\Models\User\UserClientLink',
            'UserId',
            'UserId'
        );
    }

    public function itemAssigned() {
        return $this->hasOne(
            'App\Models\Technology\ItemAssigned',
            'UserId',
            'UserId'
        );
    }

    public function getPartnerAttribute() {
        $partner = CompanyContact::where([
            'ContactEmail' => $this->Email,
            'CompanyId' => $this->userClientLink->CompanyId
        ])->first();

        return $partner ? true : false;
    }

    // to get contact list
    // there can be multiple contacts with same email but associated to different companies
    public function companyContact() {
        return $this->hasMany(
            'App\Models\Company\CompanyContact',
            'ContactEmail',
            'Email'
        );
    }

    /**
     * Get company timezone attribute.
     *
     * @return object|null
     */
    public function getCompanytimezoneAttribute() {
        return Client::with('timezone')
            ->where('ClientId', $this->currentUserClient())
            ->first();
    }

    /**
     * Get current logged-in user's client.
     *
     * @return int|null
     */
    private function currentUserClient() {
        $client = $this->userClientLink()->first();
        return $client ? $client->ClientId : $client;
    }

    /**
     * Get timezone to be applied.
     *
     * @return object|null
     */
    public function getTzappliedAttribute() {
        if ($this->TimeZoneId == 1) {
            $companyTimezone = $this->getcompanytimezoneAttribute();
            return $companyTimezone ? $companyTimezone->timezone : null;
        } else {
            return $this->timezone($this->TimeZoneId);
        }
    }

    /**
     * This used to get relationship with timezone model.
     *
     * @param $value
     * @return \Illuminate\Database\Eloquent\Collection|\Illuminate\Database\Eloquent\Model|\Illuminate\Database\Eloquent\Relations\HasOne|\Illuminate\Database\Eloquent\Relations\HasOne[]|null
     */
    public function timezone($value) {
        return $this->hasOne(
            TimeZone::class,
            'TimeZoneId',
            'TimeZoneId'
        )->find($value);
    }

    /**
     * This used to set the aggregate value for timezone.
     *
     * @return \Illuminate\Database\Eloquent\Collection|\Illuminate\Database\Eloquent\Model|\Illuminate\Database\Eloquent\Relations\HasOne|\Illuminate\Database\Eloquent\Relations\HasOne[]|null
     */
    public function getTimezoneAttribute() {
        return $this->timezone($this->TimeZoneId);
    }
}

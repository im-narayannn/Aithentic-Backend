<?php

namespace App\Models\Alerts;


use App\Models\Contract\Contract;
use App\Models\Message\MessageItemTech;
use App\Models\Message\MessageLink;
use App\Models\Message\MessagePublic;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use App\Services\Traits\v8\AlertTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;


class Alert extends Model
{
    use AlertTrait;
    /**
     * @var int
     */
    public $userId;

    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var string
     */
    protected $table = 'Alert';

    /**
     * @var string
     */
    protected $primaryKey = 'AlertId';

    /**
     * @var string[]
     */
    protected $fillable = [
        'UserId',
        'ClientId',
        'AlertSourceTypeId',
        'EntityId',
        'IsRead',
        'Content',
        'AlertType',
        'Status',
        'UpdatedAt',
        'CreatedAt'
    ];

    /**
     * @const int
     */
    const INACTIVE = 2;
    const ACTIVE = 1;
    const DELETED = 3;

    const ITEM_ADDED = 7; // Change && Entity !=0
    const ITEM_UPDATED = 12; // Change && Entity !=0
    const ITEM_AUDIT = 17; // Change && Entity !=0
    const ITEM_LOCATION_UPDATED = 13; // Not in use

    const CONTRACT_ACTIVE = 1; // Response && Entity !=0
    const CONTRACT_PENDING = 2; // Response && Entity !=0
    const CONTRACT_ACCEPT = 3; // Response && Entity !=0
    const CONTRACT_DECLINED = 4; // Response && Entity !=0
    const CONTRACT_SUSPENDED = 5; // Response && Entity !=0
    const CONTRACT_CANCELLED = 6; // Response && Entity !=0
    const CONTRACT_REACTIVATE = 9; // Response && Entity !=0
    const CONTRACT_END = 14; // Response && Entity !=0
    const CONTRACT_ABOUT_END = 22;  // Response && Entity !=0

    const MSG_RECEIVED = 11; // System && Entity != 0
    const REPLY_MSG_RECEIVED = 21; // System && Entity != 0

    const SUBS_CREATED = 18; // System && Entity != 0
    const SUBS_UPDATED = 19; // System && Entity != 0

    const ACCOUNT_REACTIVATED = 8; // System && Entity =0
    const PASSWORD_UPDATED = 20; // System && Entity =0
    const WELCOME = 15; // System && Entity =0
    const SETUP = 16; // System && Entity =0

    const ACCOUNT_CONTRACT_REACTIVATED = 23; // Response  && Entity =0
    const NEW_MESSAGE_ASSET = 26;
    const REPLY_MESSAGE_ASSET = 27;
    // Not Implemented Yet
    const LOCATION_ADDED = 28;
    const LOCATION_UPDATED = 29;
    const PARTNER_ADDED = 30;

    const PAGE = 20;
    const ONE_MONTH = 24;
    const TWO_MONTH = 25;
    const ACCOUNT_CANCELLED = 10; // System && Entity =0
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    const CONTRACT_CANCEL_REQUEST = 28;
    const DECLINE_CANCEL_REQUEST = 29;
    const CONTRACT_CANCEL_WITHDRAW = 30;
    const CONTRACT_WITHDRAW = 31;
    const EOL = 32;

    const ALERT_SOURCE_TYPE_RENEWAL = 33; //Renewal date alert source type
    const ALERT_NOT_READ = 0;  //alert not read
    const ACCOUNT_SUSPENDED = 34;
    const ACCOUNT_SUSPEND_REQUESTED = 35;
    const ACCOUNT_SUSPEND_WITHDRAWN = 36;
    const ASSET_LOCATION_CHANGE_PARTNER = 37;
    const MAC_ATTRIBUTE_ADDED = 52;
    const SPECIFIC_ASSET_LIMIT_ALERT = 55;
    const CONNECTOR = 58;
    const SUBCRIPTION_CONNECTOR = 60;
    const CONNECTOR_ENCRYPTION = 61;
    const SUBSCRIPTION_CONNECTOR_FAILED = 'failed';
    const SUBSCRIPTION_CONNECTOR_ENCRYPTION = 'M365ENCRYPTIONERROR';
    const OCS_CREATED = 'Alert when a asset is created via OCS.';
    const OCS_MATCHED = 'Alert when a asset is matched via OCS.';

    protected $changeArray;
    public function __construct() {
        $this->changeArray = [
            Alert::ITEM_ADDED,
            Alert::ITEM_UPDATED,
            Alert::ITEM_AUDIT,
            Alert::ASSET_LOCATION_CHANGE_PARTNER,
            Alert::ITEM_LOCATION_UPDATED,
            // $this->getOCSAlertSourceTypeId(CREATE),
            // $this->getOCSAlertSourceTypeId(MATCHED)
        ];
    }

    /**
     * @var string[]
     */
    protected $hidden = [
        'UpdatedAt'
    ];

    /**
     * @var string[]
     */
    protected $appends = [
        'redirect',
        'MessageId',
        'EntityId',
        'AssetId'
    ];

    /**
     * @var int[]
     */
    protected $contractArray = [
        1,
        2,
        3,
        4,
        5,
        6,
        9,
        14,
        22,
        28,
        29,
        30,
        31
    ];

    /**
     * @var int[]
     */
    protected $messageArray = [
        11,
        21,
        26,
        27
    ];

    /**
     * @var int[]
     */
    protected $susbscriptionArray = [18, 19];

    /**
     * @var int[]
     */
    protected $techDeletedStatus = [7, 11, 13, 15];

    /**
     * @var int
     */
    public $entity;

    /**
     * @var bool
     */
    public $accessPermission = false;

    public function getEntityIdAttribute()
    {
        if (
            $this->AlertSourceTypeId == 26 ||
            $this->AlertSourceTypeId == 27
        ) {

            return MessageItemTech::find(
                $this->attributes['EI']
            )->ItemTechId;
        }

        return $this->attributes['EI'];
    }

    public function getMessageIdAttribute()
    {
        if (
            $this->AlertSourceTypeId == 26 ||
            $this->AlertSourceTypeId == 27
        ) {

            return MessageItemTech::find(
                $this->attributes['EI']
            )->ClientMessageId;
        }
    }

    public function getAssetIdAttribute()
    {
        if (
            $this->AlertSourceTypeId == Alert::NEW_MESSAGE_ASSET ||
            $this->AlertSourceTypeId == Alert::REPLY_MESSAGE_ASSET ||
            $this->AlertSourceTypeId == Alert::ASSET_LOCATION_CHANGE_PARTNER ||
            $this->AlertSourceTypeId == Alert::ITEM_LOCATION_UPDATED
        ) {

            return ItemTech::find($this->EntityId)->AssetId;
        }
    }

    /**
     * @return void
     */
    public function getRedirectAttribute() {
        if ($this->AlertType == 'System') {
            $res = $this->entity = $this->handleSystemAlerts();
        } elseif ($this->AlertType == 'Response') {
            $res =  $this->entity = $this->handleResponseAlerts();
        } elseif ($this->AlertType == 'Change') {
            $res =  $this->entity = $this->handleChangeAlerts();
        } else {
            $res =  $this->entity;
        }
        return $res;
    }

    private function handleSystemAlerts() {
        if (in_array($this->AlertSourceTypeId, $this->messageArray) && $this->EntityId != 0) {
            return $this->processMessageAlert();
        } elseif (in_array($this->AlertSourceTypeId, $this->susbscriptionArray) && $this->EntityId != 0) {
            return $this->entity = false;
        } elseif (
            in_array($this->AlertSourceTypeId, [17, 32, Alert::ALERT_SOURCE_TYPE_RENEWAL]) &&
            $this->EntityId != 0
        ) {
            return $this->createRenewalEntity();
        }

        $this->entity = false;
    }

    private function processMessageAlert() {
        if ($this->AlertSourceTypeId == 26 || $this->AlertSourceTypeId == 27) {
            $this->entity['Deleted'] = $this->checkStatus($this->EntityId);
            $this->entity['Permission'] = $this->permission($this->EntityId);
            $this->entity['MessageId'] = $this->MessageId;
        } else {
            $this->entity['Deleted'] = $this->checkMsgStatus($this->EntityId);
            $this->entity['Permission'] = MessageLink::where([
                'UserId' => $this->UserId,
                'ClientMessageId' => $this->EntityId
            ])->first() ? true : false;
            $this->entity['MessageId'] = $this->EntityId;
        }
        return $this->entity;
    }

    private function createRenewalEntity() {
        return array(
            'ItemTechId' => $this->EntityId,
            'Deleted' => $this->checkStatus($this->EntityId),
            'Permission' => $this->permission($this->EntityId),
        );
    }

    private function handleResponseAlerts() {
        return (in_array($this->AlertSourceTypeId, $this->contractArray) && $this->EntityId != 0) ?
            array(
                'ContractId' => $this->EntityId
            ) : false;
    }

    private function handleChangeAlerts() {
        return (in_array($this->AlertSourceTypeId, $this->changeArray) && $this->EntityId != 0) ?
            array(
                'ItemTechId' => $this->EntityId,
                'Deleted' => $this->checkStatus($this->EntityId),
                'Permission' => $this->permission($this->EntityId)
            ) : false;
    }

    /**
     * @return void
     */
    public function permission($itemId) {
        $user = User::where('UserId', $this->UserId)->first();

        $contractIds = Contract::where('CompanyIdTo', $user->userClientLink->CompanyId)
            ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
            ->where('ct.ClientRoleIdTo', $user->userClientLink->userClient->RoleId)
            ->pluck('ContractPermissionId', 'ContractId')
            ->toArray();

        $contractItems = DB::table('ContractItemTech')
            ->whereIn('ContractItemTechStatus', [1, 2, 4])
            ->whereIn('ContractId', array_keys($contractIds))
            ->where('ItemTechId', $itemId)
            ->get();

        $permission = null;

        // get each contract with permission
        foreach ($contractIds as $contractId => $permissionId) {
            // get list of itemtechid from contract
            // return multiple values as one contract can have multiple tech
            $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                ->pluck('ContractItemTechStatus', 'ItemTechId');

            // associate permission with each itemtech
            foreach ($itemTechId as $techId => $status) {
                // check if there is already tech exists with permission read, then overwrite it
                if ($permission == 1 || $permission == null) {
                    $permission = $permissionId;
                } else {
                    $permission = 1;
                }
            }
        }

        return $permission;
    }

    /**
     * get item status, redirect if tech not deleted
     *
     * @param int
     * @return bool
     */
    private function checkStatus($itemTechId): bool {
        return in_array(
            ItemTech::find($itemTechId)->LifeCycleStatusId,
            $this->techDeletedStatus
        );
    }

    /**
     * get message status, redirect if message not deleted
     *
     * @param int
     * @return bool
     */
    private function checkMsgStatus($msgId): bool {
        $msg = MessagePublic::where('ClientMessageId', $msgId)
            ->first();

        return $msg ? $msg->IsDeleted == 1 : false;
    }

    /**
     * This used to create relationship with Source Type
     *
     * @return BelongsTo
     */
    public function source(): BelongsTo {
        return $this->belongsTo(SourceType::class, 'AlertSourceTypeId')
            ->select('AlertSourceTypeId', 'SourceDef');
    }
}

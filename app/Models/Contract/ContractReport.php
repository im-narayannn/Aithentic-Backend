<?php

namespace App\Models\Contract;

use App\Models\Company\CompanyContact;
use App\Models\Message\MessageContract;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use Illuminate\Database\Eloquent\Model;

class ContractReport extends Model
{
    /**
     * @var string
     */
    protected $table = 'v_Contracts_Report_2';

    /**
     * @var array
     */
    protected $fillable = [];

    /**
     * @var string
     */
    protected $primaryKey = 'ContractId';

    /**
     * @var array
     */
    protected $appends = [
        'Contact',
        'ContactsCC',
        'IsRead',
        'WithdrawRequest',
        'WithdrawCancelRequest',
        'LetsTalk',
        'MessageId'
    ];

    /**
     * get main user
     */
    public function getContactAttribute()
    {
        return $this->ReceivingUserIdTo ? User::selectRaw('concat(FirstName, " ", LastName) as ContactName, Email as ContactEmail')->find($this->ReceivingUserIdTo) : CompanyContact::selectRaw('ContactName, ContactEmail')->find($this->ReceivingCompanyContactIdTo);
    }

    /**
     * add read attribute in appends array
     */
    public function getIsReadAttribute()
    {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $contractData = \DB::table('ContractRead')->where(['UserId' => auth('api')->user()->UserId, 'ContractId' => $this->ContractId])->first();
        return ($contractData || ($this->ClientId == $clientId && (!$this->ClientIdTo || $this->ClientIdTo != $clientId))) ? 1 : 0;
    }

    /**
     * message id for lets talk
     */
    public function getMessageIdAttribute() {
        $message = MessageContract::where(['ContractId' => $this->ContractId, 'MessageType' => 'CancelRequest'])->orderBy('CreatedAt', 'desc')->first();
        return $message ? $message->ClientMessageId : null;
    }

    /**
     * add withdraw request when status pending only for who created contract
     */
    public function getWithdrawRequestAttribute()
    {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $createdBy = Contract::find($this->ContractId)->CreatedBy;
        $createdBy = UserClientLink::where('UserId', $createdBy)->first()->ClientId;
        if($createdBy == $clientId && $this->ContractStatusId == Contract::PENDING) {
            return true;
        }
        return false;
    }

    /**
     * add withdraw cancellation request for who created cancellation request
     */
    public function getWithdrawCancelRequestAttribute()
    {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $updatedBy = Contract::find($this->ContractId)->UpdatedBy;
        $createdBy = UserClientLink::where('UserId', $updatedBy)->first()->ClientId;
        if($createdBy == $clientId && $this->ContractStatusId == Contract::CANCEL_REQUEST) {
            return true;
        }
        return false;
    }

    /**
     * add lets talk at partner end
     */
    public function getLetsTalkAttribute()
    {
        $updatedBy = Contract::find($this->ContractId)->UpdatedBy;
        $client = UserClientLink::where('UserId', $updatedBy)->first()->ClientId;
        $clientTo = $client == $this->ClientIdTo ? $this->ClientId : $this->ClientIdTo;
        $clientId = auth('api')->user()->userClientLink->ClientId;
        if($clientTo == $clientId && $this->ContractStatusId == Contract::CANCEL_REQUEST) {
            return true;
        }
        return false;
    }

    /**
     * get cc users
     */
    public function getContactsCCAttribute()
    {
        $contacts = ContractEmailCC::where('ContractId', $this->ContractId)->select('CompanyContactId', 'UserId', 'ContactName', 'ContactEmail')->get();
        $data = array();
        foreach($contacts as $contact)
        {
            if($contact->UserId) {
                $user = User::selectRaw('concat(FirstName, " ", LastName) as ContactName, Email as ContactEmail')->find($contact->UserId);
                array_push($data, $user);
            } else if($contact->CompanyContactId) {
                $companyContact = CompanyContact::selectRaw('ContactName, ContactEmail')->find($contact->CompanyContactId);
                array_push($data, $companyContact);
            } else {
                array_push($data, ['ContactName' => $contact->ContactName, 'ContactEmail' => $contact->ContactEmail]);
            }
        }
        return $data;
    }
}
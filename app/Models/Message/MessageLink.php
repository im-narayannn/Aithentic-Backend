<?php

namespace App\Models\Message;

use App\Models\Company\CompanyClientLink;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;

class MessageLink extends Model
{
    /**
     * @var string
     */
    protected $table = 'ClientMessageLink';
    
    /**
     * @var string
     */
    protected $primaryKey = 'ClientMessageLinkId';
    
    /**
     * @var array
     */
    protected $fillable = [
        'ClientId', 
        'UserId',  
        'IsPublic', 
        'ClientMessageId', 
        'ClientMessageLinkStatus',
        'IsFlag'
    ];

    /**
     * @var array
     */
    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    /**
     * @var array
     */
    protected $appends = [
        'username',
        'useremail',
        'companyname'
    ];

    /**
     * @var string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var string
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var int
     */
    const PUBLIC = 1;
    
    /**
     * @var int
     */
    const DELETED = 3;

    /**
     * @var int
     */
    const PAGE_COUNT_10 = 10;

    public function getParent() {
        return $this->hasOne('App\Models\Message\Message', 'ClientMessageId', 'ClientMessageId');
    }

    public function user()
    {
        return $this->hasOne('App\Models\User\User', 'UserId', 'UserId');
    }

    /**
     * get sender name
     */
    public function getUsernameAttribute()
    {
        $user = User::find($this->UserId);
        return $user->FirstName.' '.$user->LastName;
    }

    /**
     * get sender email
     */
    public function getUseremailAttribute()
    {
        return User::find($this->UserId)->Email;
    }

    /**
     * get company name of sender
     */
    public function getCompanynameAttribute()
    {
        return CompanyClientLink::join('Company as c', 'c.CompanyId', '=', 'CompanyClientLink.CompanyId')
                            ->where('CompanyClientLink.ClientId', $this->ClientId)
                            ->select('c.CompanyName')
                            ->first()->CompanyName;
    }
}

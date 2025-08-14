<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;

class UserInviteEmail extends Model
{

    protected $table = 'UserInviteEmails';

    protected $primaryKey = 'UserInviteEmailId';

    protected $fillable = ['Email', 'Token', 'UserInviteEmailId', 'UserType', 'CompanyRoleId', 'ContractId', 'Status', 'MailType'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';

    const TeamMember = "TeamMember";
    const Partner = "Partner";
    const DEFAULT_COMPANY_ROLE = 1;
    const PAYMENT = 'Payment';

    public static function getdata($token)
    {
        return UserInviteEmail::where('token', $token)->first();
    }
}

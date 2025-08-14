<?php

namespace App\Models\Request;

use Illuminate\Database\Eloquent\Model;

class CancellationRequest extends Model
{
    protected $table= 'CancellationRequest';

    protected $primaryKey = 'CancellationRequestId';

    protected $fillable = ['ClientId', 'ReasonsToLeave', 'ReplacePlatform', 'ChancesOfReturn', 'Feedback', 'AdminActionReason', 'Status', 'IsRead'];

    const CREATED_AT        = 'CreatedAt';
    const UPDATED_AT        = 'UpdatedAt';
    const CANCELLED         = 'Cancelled';
    const REQUEST_PENDING   = 'Pending';
    const REQUEST_APPROVED  = 'Approved';
    const REQUEST_DECLINED  = 'Declined';
    const ALERT_TEMPLATE_ID = '10';
    const ADMIN_CLIENT_ID   = '1';
    const ACCOUNT_CANCEL_REQUESTED = 'AccountCancellationRequested';
}

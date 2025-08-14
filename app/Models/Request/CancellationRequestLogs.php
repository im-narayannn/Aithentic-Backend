<?php

namespace App\Models\Request;

use Illuminate\Database\Eloquent\Model;

class CancellationRequestLogs extends Model
{
    protected $table = 'CancellationRequestLogs';

    protected $primaryKey = 'CancellationRequestLogId';

    protected $fillable   = ['ClientId', 'CancellationRequestId', 'ReasonsToLeave', 'ReplacePlatform', 'ChancesOfReturn', 'Feedback', 'AdminActionReason', 'Status', 'CreatedBy', 'UpdatedBy'];

    const UPDATED_AT = 'UpdatedAt';
    const CREATED_AT = 'CreatedAt';
}

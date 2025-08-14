<?php

namespace App\Models\Request;

use Illuminate\Database\Eloquent\Model;

class SuspendRequest extends Model
{
    /**
     * @var string
     */
    protected $table= 'SuspendSubscriptionRequest';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'SuspendSubscriptionRequestId';

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';
    const SUSPEND_REQUESTED = 'SuspendRequested';
    const CANCEL_REQUESTED = 'CancellationRequested';
    const SUSPENDED = 'Suspended';
    const CANCELLED = 'Cancelled';
    const SUSPEND_REACTIVATED = 'SuspendReactivated';
    const CANCEL_REACTIVATED = 'CancelReactivated';
    const SUSPEND_REQUEST_WITHDRAWN = 'SuspendRequestWithdrawn';
    const CANCEL_REQUEST_WITHDRAWN = 'CancellationRequestWithdrawn';
    const SUSPEND = 'suspend';
    const REACTIVATE = 'restore';
    const WITHDRAWSUSPEND = 'withdrawsuspend';
    const FOREVER = '2025-01-01 00:00:00';
    const COUNT_ZERO = '0';
    const FIFTEENTH_DAY = 15;
    const SEVENTH_DAY = 7;
    const THIRD_DAY = 3;
    const ONE_DAY   = 1;
}

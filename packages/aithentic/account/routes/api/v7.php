<?php
use Illuminate\Support\Facades\Route;
use Aithentic\Account\Http\Controllers\api\v7\AccountController;

// account routes
Route::prefix('account')->group(function () {
    Route::post(
        'account-suspend',
        [
            AccountController::class,
            'suspendAccount'
        ]
    ); // Suspend account
    Route::put(
        'account-restore',
        [
            AccountController::class,
           'restoreAccount'
        ]
    ); // Restore account
    Route::put(
        'account-suspend-withdraw',
        [
            AccountController::class,
           'suspendWithdrawAccount'
        ]
    ); // Withdraw suspend account request
    Route::get(
        'previous-subscription',
        [
            AccountController::class,
            'getPreviousSuscription'
        ]
    ); // Previous Subscription
    Route::put(
        'cancel-account',
        [
            AccountController::class,
           'cancelAccount'
        ]
    );// Cancel Account
});

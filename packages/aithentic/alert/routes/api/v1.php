<?php
use Illuminate\Support\Facades\Route;
use Aithentic\Alert\Http\Controllers\api\v1\AlertController;

/**
 * This used to define the Alert Routes
 *
 */
Route::prefix('alerts')->group(function () { //clouser
    Route::get('general', [AlertController::class, 'getAlertDaysAccType']);
    Route::get('alert', [AlertController::class, 'getAlerts']);
    //Route::get('unread-message', [AlertController::class, 'checkUnreadMessage']);
    Route::get('get-alert-setting', [AlertController::class, 'getAlertSetting']);
    Route::post('update-alert-setting', [AlertController::class, 'updateAlertSettings']);
    Route::put('read-notification/{type}/{all}/{notificationId?}', [AlertController::class, 'readNotification']);
    Route::get('check-unread-notification', [AlertController::class, 'unreadNotification']);
    Route::get('agent-discovery', [AlertController::class, 'agentDiscovery']);
    Route::get('connectors', [AlertController::class, 'connectors']);
});

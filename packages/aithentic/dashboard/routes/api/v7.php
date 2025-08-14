<?php
use Illuminate\Support\Facades\Route;
use Aithentic\Dashboard\Http\Controllers\api\v7\DashboardController;

// dashboard routes
Route::prefix('dashboard')->group(function () {
    Route::get('charts', [DashboardController::class, 'index']);
    Route::get('tech-group', [DashboardController::class, 'techGroup']);
    Route::get('tech-types', [DashboardController::class,'techTypes']);
    Route::get('tech-types-location', [DashboardController::class, 'techTypesLocation']);
    Route::get('shared-tech', [DashboardController::class, 'sharedTech']);
    Route::get('shared-tech-msg', [DashboardController::class, 'sharedTechMsg']);
    Route::get('tech-aging', [DashboardController::class, 'techAging']);
    Route::get('tech-aging-manufacturer', [DashboardController::class,'techAgingManufacturer']);
    Route::get('tech-aging-manufacturer-orders', [DashboardController::class, 'techAgingManufacturerOrders']);
    Route::get('tech-forecast-spend', [DashboardController::class, 'techForecastSpend']);
    Route::get('tech-forecast-spend-manufacturer', [DashboardController::class, 'techForecastSpendManufacturer']);
    Route::get('tech-forecast-spend-model', [DashboardController::class, 'techForecastSpendModel']);
    Route::get('tech-auto-renew-forecast', [DashboardController::class, 'techAutoRenewForecast']);
    Route::get('tech-auto-renew-forecast-manufacturer', [DashboardController::class, 'techAutoRenewForecastManufacturer']);
    Route::get('tech-auto-renew-forecast-model', [DashboardController::class, 'techAutoRenewForecastModel']);
});

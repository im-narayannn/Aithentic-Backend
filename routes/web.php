<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::prefix('contract')->group(function () {
  Route::get('get-file/{ContractTermId}', 'web\ContractController@getContractHtml');
  Route::get('dynamic-contarct-file/{ContractId}', 'web\ContractController@dynamicContarctHtmlContent');
  Route::get('download-contract-pdf/{ContarctId}', 'web\ContractController@downloadContractPdf');
  Route::get('get-terms-privacy', 'web\ContractController@getPrivacyPolicyAndTermsPdf');
  Route::get('download-terms-pdf', 'web\ContractController@downloadTermsPdf');
  
});
Route::get('subscription/download-invoice', 'web\SettingController@downloadInvoice');

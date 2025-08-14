<?php

use App\Http\Controllers\api\v7\AuthController;
use App\Http\Controllers\api\v7\LocationController;
use App\Http\Controllers\api\v7\ManagementConsole;
use App\Http\Controllers\api\v7\OCSAgentController;
use App\Http\Controllers\api\v7\OrganizationController;
use App\Http\Controllers\api\v7\PartnerController;
use App\Http\Controllers\api\v7\PaymentController;
use App\Http\Controllers\api\v7\ReportsController;
use App\Http\Controllers\api\v7\SettingController;
use App\Http\Controllers\api\v7\SubscriptionConnectorsController;
use App\Http\Controllers\api\v7\ConnectorReportController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\v2\MessageController;
use App\Http\Controllers\api\v7\AdvancedViewController;
use App\Http\Controllers\api\v7\AMDController;
use App\Http\Controllers\api\v7\BulkUploadController;
use App\Http\Controllers\api\v7\CCMController;
use App\Http\Controllers\api\v7\SoftwareMonitorController;
use App\Http\Controllers\api\v7\TechnologyController;
use App\Http\Controllers\api\v8\TechnologyController as TechnologyControllerV8;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

/*-------------------------------Register Api's---------------------------------------*/

Route::prefix('v7')->namespace('api\v7')->group(function () {


    Route::post('register', 'RegisterController@register');
    Route::get('client-roles', 'RegisterController@getClientRoles');
    Route::post('send-otp', 'RegisterController@sendOtp');
    Route::post('verify-otp', 'RegisterController@VerifyOtp');
    Route::get('verify/{id}', 'RegisterController@Verify')->name('login-v7');
    Route::post('update-email', 'RegisterController@UpdateEmail');
    Route::post('create-account', 'RegisterController@CreateAccount');
    Route::post('resend-email', 'RegisterController@ResendEmail');
    Route::post('client-exists-email', 'RegisterController@clientExistsMail');
    Route::put('client-domains', 'RegisterController@updateCleintDomains');
    Route::get('brand-product', [TechnologyController::class, 'getBrandQuery']);
    Route::post('unmatch-assets', [OCSAgentController::class, 'unMatchAssets']);
    Route::post('disconnect-connector', [SettingController::class, 'disconnectSubscriptionConnector']);
    Route::post('connector-alerts', [SubscriptionConnectorsController::class, 'connectorAlerts']);
    Route::post('connector-status', [SubscriptionConnectorsController::class, 'connectorStatus']);

  /*------------------------------- Country State City-----------------------------------------*/
    Route::get('country-states-cities', 'SettingController@getCountriesStatesCities');
    Route::post('country-states-cities-multiple', 'SettingController@getCountriesStatesCities');


  /*------------------------------- Link Expire -----------------------------------------*/
    Route::post('check-link-expired', 'RegisterController@linkExpired');
    Route::post('resend-link', 'RegisterController@resendLink');

  /*-------------------------------Login-Logout Api's---------------------------------------*/
    //api to be used in mobile interface
    Route::post('mobile-login', [AuthController::class, 'mobileLogin']);
    Route::post('logout', 'AuthController@logout');
    Route::post('refresh', 'AuthController@refresh')->middleware('checkClientActive');
});


/*--------------------------Forget-Password Api's-------------------------------------*/
Route::post('v7/forget-password', 'api\v7\ForgetPasswordController@postEmail');
Route::post('v7/reset-password', 'api\v7\ForgetPasswordController@updatePassword');

/*-------------------------------Assistance Api's---------------------------------------*/
Route::post('v7/create-assistance', 'api\v7\AssistanceController@create');

/**------------------------------Update Subscription table with webhook ----------------------------- */
Route::post('v7/stripe-webhook', [PaymentController::class, 'updateSubscription']);

/*-------------------------------Member Type Api's---------------------------------------*/
Route::get('getmembertype', 'api\v7\RegisterController@MemberType');

Route::middleware('auth:api')->prefix('v7')->namespace('api\v7')->group(function () {

  Route::post('auth-client', 'AuthController@login');

  //get-authenticated-user api will be deprecated
  Route::get('get-authenticated-user', 'AuthController@getAuthUser');

  Route::prefix('auth-info')->group(function() {
    Route::get('user', 'AuthController@user');
    Route::get('company', 'AuthController@company');
    Route::get('subscription', 'AuthController@subscription');
    Route::get('permission', 'AuthController@permission');
    Route::get('other', 'AuthController@otherInfo');
  });

  /*-------------------------------Profile Api's---------------------------------------*/
  Route::post('profile', 'RegisterController@SaveProfile')->middleware('checkClientActive');
  Route::post('update-password', 'RegisterController@updatePassword')->middleware('checkClientActive');
  Route::get('get-time-zones', 'RegisterController@getTimeZones');
  Route::get('get-languages', 'RegisterController@getLanguages');
  Route::get('get-date-formats', 'RegisterController@getDateFormats');
  Route::get('get-currencies', 'RegisterController@getCurrencies');
  Route::post('update-company-image', 'RegisterController@updateCompanyImage')->middleware('checkClientActive');
  Route::get('company-business-url', 'RegisterController@getDomains');
  Route::get('check-business-url-used', 'RegisterController@checkDomainUsed')->middleware('checkClientActive');
  Route::post('create-update-business-url', 'RegisterController@createUpdateDomains')->middleware('checkClientActive');
  Route::get('get-timezone-applied', 'RegisterController@getTzApplied');

  /*-------------------------------Location Api's---------------------------------------*/
    Route::prefix('location')->group(function () {
        Route::post('save-update', 'LocationController@storeOrUpdate')->middleware('checkClientActive');
        Route::post('delete', 'LocationController@delete')->middleware('checkClientActive');
        Route::post('list', [LocationController::class,'getLocation']);
        Route::get('dropdown', 'LocationController@getLocationForDropdown');
        Route::get('find', 'LocationController@find');
        Route::get('group', 'LocationController@getLocationGroupedByName');
        Route::post('asc-order', 'LocationController@getLocationInAscDescOrder');
        Route::post('filter-country-state-city', 'LocationController@getLocationFilterCountryStateCity');
        Route::post('filter-name', 'LocationController@getLocationNames');
        Route::post('export-data', 'LocationController@exportData')->middleware('checkClientActive');
        Route::post('validate-bulk-locations', 'LocationController@validateBulkLocations')->middleware('checkClientActive');
        Route::post('insert-bulk-locations', 'LocationController@insertBulkLocations')->middleware('checkClientActive');
        Route::post('activate-deactivate', 'LocationController@activateDeactivateLocation')->middleware('checkClientActive');
        Route::post('delete-IPSubnet','LocationController@deleteIPSubnet')->middleware('checkClientActive');
        Route::get('location-hierarchy-dropdown','LocationController@locationHierarchyDropdown')->middleware('checkClientActive');
        Route::post('get-location-hierarchy','LocationController@getlocationHierarchy')->middleware('checkClientActive');
    });

  /*-------------------------------Partner Api's---------------------------------------*/
    Route::prefix('partner')->group(function () {
        Route::get('get-business-names', 'PartnerController@getBusinessNames');
        Route::get('get-business-url', 'PartnerController@getBusinessUrls');
        Route::get('get-address-list', 'PartnerController@getAddressList');
        Route::get('get-countries-list', 'PartnerController@getCountriesList');
        Route::get('get-contact-list', 'PartnerController@getContactList');
        Route::get('get-location-list', 'PartnerController@getLocationList');
        Route::post('save-update', 'PartnerController@storeOrUpdate')->middleware('checkClientActive');
        Route::post('create-update-address', 'PartnerController@createOrUpdateAddress')->middleware('checkClientActive');
        Route::post('create-update-contact', 'PartnerController@createOrUpdateContact')->middleware('checkClientActive');
        Route::post('delete-address', 'PartnerController@deleteAddress')->middleware('checkClientActive');
        Route::get('check-contact-delete', 'PartnerController@checkContactCanBeDel')->middleware('checkClientActive');
        Route::post('delete-contact', 'PartnerController@deleteContact')->middleware('checkClientActive');
        Route::get('get-added-addresses', 'PartnerController@getAddedAddressList');
        Route::get('get-added-contacts', 'PartnerController@getAddedContacts');
        Route::post('delete-activate-deactivate', 'PartnerController@deleteActivateDeactivate')->middleware('checkClientActive');
        Route::get('get-partner', 'PartnerController@getPartner');
        Route::get('find', 'PartnerController@find');
        Route::post('group', 'PartnerController@getPartnerGroupedByName');
        Route::post('asc-order', 'PartnerController@getPartnerInAscDescOrder');
        Route::post('inactive-active', 'PartnerController@inactiveActivePartner')->middleware('checkClientActive');
        Route::post('status', 'PartnerController@getPartnerAccStatus');
        Route::post('get-partner-list', 'PartnerController@getPartnersList');
        Route::get('check-contact-exists', 'PartnerController@checkContactExists');
        Route::post('partner-detail-export', 'PartnerController@partnerDetailExport')->middleware('checkClientActive');
        Route::post('partner-export-list', 'PartnerController@partnerListExport')->middleware('checkClientActive');
        Route::post('partner-detail-export', 'PartnerController@partnerDetailExport')->middleware('checkClientActive');
        Route::post('validate-address', [PartnerController::class, 'validateAddress'])->middleware('checkClientActive');
        Route::post('validate-contact', [PartnerController::class, 'validateContact'])->middleware('checkClientActive');
    });

  /*-------------------------------Team Member Api's---------------------------------------*/
    Route::prefix('team-member')->group(function () {
        Route::post('save-update', 'TeamController@storeOrUpdate')->middleware('checkClientActive');
        Route::delete('delete', 'TeamController@delete')->middleware('checkClientActive');
        Route::get('', 'TeamController@getTeamMember');
        Route::get('find', 'TeamController@find');
        Route::get('location', 'TeamController@getTeamMemberLocation'); //NOT IN USE ANYMORE
        Route::get('status', 'TeamController@getTeamMemberAccStatus');
        Route::post('activate-deactivate', 'TeamController@activiateDeactiviateTeamMember')->middleware('checkClientActive');
        Route::get('permission', 'TeamController@getTeamMemberPermission');
        Route::post('asc-order', 'TeamController@getTeamMemberInAscDescOrder');
        Route::post('assinged-users', 'TeamController@assignedUsers');
        Route::post('update-assigned-users', 'TeamController@updateAssignedUsers')->middleware('checkClientActive');
        Route::post('delete-assigned-users', 'TeamController@deleteAssignedUsers')->middleware('checkClientActive');
        Route::post('validate-bulk', 'TeamController@validateBulk')->middleware('checkClientActive');
        Route::post('create-bulk', 'TeamController@createBulk')->middleware('checkClientActive');
        Route::put('resend-invite', 'TeamController@resendTeamMemberInvite')->middleware('checkClientActive');
        Route::post('assigned-users/validate', 'TeamController@validateBulkAssignedUsers')->middleware('checkClientActive');
        Route::post('assigned-users', 'TeamController@insertBulkAssignedUsers')->middleware('checkClientActive');
        Route::get('asset-history', 'TeamController@getAssetHistory')->middleware('checkClientActive');
        Route::get('location-filter', 'TeamController@getlocations')->middleware('checkClientActive');
    });

  /*-------------------------------Alert Api's---------------------------------------*/
    // move to package alert
    // Route::post('addteammember', 'TeamController@Create');
    // Route::delete('deleteteammember/{id}', 'TeamController@Delete');
    Route::get('functions', 'SettingController@getFunction');
    Route::get('user-roles', 'SettingController@getUserRoles');
    Route::get('status', 'SettingController@getPartnerOrUserStatus');
});

/*-------------------------------Privacy Policy and Terms and Condition Api ---------------*/
Route::prefix('v7')->namespace('api\v7')->group(function () {
    Route::get('privacy-policy', 'SettingController@getPrivacyPolicy');
    Route::get('terms-and-condition', 'SettingController@getTermsAndConditions');

  /*--------------------------------Update Profile Flag Api------------------------------*/
    Route::post('update-profile-flag', 'RegisterController@UpdateProfileFlag')->middleware('checkClientActive');

});

Route::middleware('auth:api')->prefix('v7')->namespace('api\v7')->group(function () {
  /*-------------------------------Suggested Articles Api------------------------------*/
    Route::get('get-suggested-articles', 'SettingController@getSuggestedArticles');
    Route::get('share-aithentic-experience', 'RegisterController@shareAithenticExperience')
      ->middleware('checkClientActive');

   /*-------------------------------INFOCONTEXT Api------------------------------*/
   Route::get('get-infocontext', 'SettingController@getinfoContext');

   Route::post('get-infocontext-updated', 'SettingController@getinfoContextUpdated');

    /*---------------------------------organization----------------------------------------*/
    Route::put('asset_config', 'OrganizationController@assetConfig')->middleware('checkClientActive');
    Route::get('pre-set-departments', 'OrganizationController@getPresetDepartmentList');
    Route::post('department', 'OrganizationController@addDepartment')->middleware('checkClientActive');
    Route::get('asset_config', 'OrganizationController@getAssetConfig');
    Route::get('departments/all', 'OrganizationController@getPreSetAndCustomDepartments');
    Route::post('departments', 'OrganizationController@listingDepartments');
    Route::post('departments/dropdown', 'OrganizationController@getDepartmentsDropdown');
    Route::post('department-hierarchy', 'OrganizationController@getDepartmentHierarchy');
    Route::put('department', 'OrganizationController@editDepartment')->middleware('checkClientActive');
    Route::get('department/{id}', 'OrganizationController@getDepartmetById');
    Route::delete('delete-department/{id}', 'OrganizationController@destroyDepartment')
      ->middleware('checkClientActive');
    Route::get('cost-centers', 'OrganizationController@getCostCenterList');
    Route::post('default-behaviour', 'OrganizationController@saveDefaultBehaviours');
    Route::get('default-behaviour', 'OrganizationController@getDefaultBehaviours');

    Route::get('notification-days', 'OrganizationController@notificationDays');
    Route::put('notification-days', 'OrganizationController@updateNotificationDays')->middleware('checkClientActive');
    Route::get('days-dropdown', 'OrganizationController@getdaysDropdown');
    Route::put('hardware-renewal-years', [OrganizationController::class, 'hardwareRenewalYears'])
      ->middleware('checkClientActive');

    Route::get('company-information', [OrganizationController::class, 'getOrganizationCompanyInfo']);
    Route::put('company-information', [OrganizationController::class, 'storeOrganizationCompanyInfo']);
    Route::get('get-industries', [OrganizationController::class, 'getIndustry']);

    Route::get('department/{clientId}/any', [OrganizationController::class, 'getDepartmentForAnyClient']);

    // Department Bulk Import
    Route::post('validate-bulk-departments',
      [OrganizationController::class, 'validateDepartmentBulkData'])
      ->middleware('checkClientActive');
    Route::post('insert-bulk-departments',
      [OrganizationController::class, 'insertBulkDepartment'])
      ->middleware('checkClientActive');

  /**------------------------------Technology apis-------------------------------------**/
    Route::get('brands', 'TechnologyController@getBrands');
    Route::post('product-list', 'TechnologyController@getProductsListDropdown');

    Route::get('get-brands-order-by-name', 'TechnologyController@getBrandsOrderByName');
    Route::get('product-attributes', 'TechnologyController@getProductAttributes');
    Route::get('filter-tech-group-list', 'TechnologyController@getTechGroupList');

    Route::post('brands', 'TechnologyController@addBrand')->middleware('checkClientActive');
    Route::put('brands', 'TechnologyController@updateBrand')->middleware('checkClientActive');

    Route::prefix('brand')->group(function () {
        Route::post('create-update-address', 'TechnologyController@createOrUpdateAddress')
          ->middleware('checkClientActive');
        Route::get('get-added-addresses', 'TechnologyController@getAddedAddressList');
        Route::get('get-brand', 'TechnologyController@getBrandDetails');
        Route::post('delete-address', 'TechnologyController@deleteAddress')->middleware('checkClientActive');
    });

    Route::get('search-brand', 'TechnologyController@searchingBrand');
    Route::get('products', 'TechnologyController@getBrandProducts');
    Route::post('view-products', 'TechnologyController@viewProducts');
    Route::post('count-products', 'TechnologyController@countProducts');
    Route::get('search-brand-name', 'TechnologyController@searchingBrandByName');
    Route::get('search-product-name', 'TechnologyController@searchingProductByName');
    Route::get('get-member-details', 'TechnologyController@getMemberDetails');
    Route::post('advance-product-search',
      [\App\Http\Controllers\api\v7\TechnologyController::class, 'getAdvanceProduct']);
    Route::post('view-brands', 'TechnologyController@viewBrands');
    Route::post('product', 'TechnologyController@addUpdateProduct')->middleware('checkClientActive');
    Route::post('validate-bulk-products', 'TechnologyController@validateBulkProducts')->middleware('checkClientActive');
    Route::post('insert-bulk-products', 'TechnologyController@insertBulkProducts')->middleware('checkClientActive');
    Route::put('product', 'TechnologyController@addUpdateProduct')->middleware('checkClientActive');
    Route::get('get-products-order-by-name', 'TechnologyController@getProductsOrderByName');
    Route::get('search-product', 'TechnologyController@searchingProduct');
    Route::get('product/{id}', 'TechnologyController@getProductById');
    Route::post('itemtech-update-message', 'TechnologyController@itemtechUpdateMessage')
      ->middleware('checkClientActive');

    Route::get('tech-groups', 'TechnologyController@getTechGroups');
    Route::get('tech-types', 'TechnologyController@getTechTypes');

    Route::get('get-life-cycle-status-list', 'TechnologyController@getLifeCycleStatusList');
    Route::get('get-department-list', 'OrganizationController@getPreSetAndCustomDepartments');
    Route::get('get-team-members-assignees-list', 'TechnologyController@getTeamMembersAndAssignees');
    Route::get('get-supplier-list', 'TechnologyController@getSupplier');
    Route::get('get-support-partner-list', 'TechnologyController@getSupportPartner');
    Route::get('search-team-members-assignees-list', 'TechnologyController@searchTeamMembersAndAssignees');
    Route::post('create-item-tech', 'TechnologyController@createItemTech')->middleware('checkClientActive');
    Route::put('item-partners', 'TechnologyController@getItemPartners')->middleware('checkClientActive');
    Route::post('create-assigned-member', 'TechnologyController@createAssignedMember')->middleware('checkClientActive');
    Route::post('upload-tech-files', 'TechnologyController@uploadTechFiles')->middleware('checkClientActive');
    Route::post('get-tech-listing', 'TechnologyController@getAddedtechListing');
    Route::put('edit-item-tech', 'TechnologyController@editTechFiles')->middleware('checkClientActive');
    Route::get('get-item-tech', 'TechnologyController@getItemTech');
    Route::get('change-asset-location', 'TechnologyController@locationPopup');
    Route::post('remove-tech-file', 'TechnologyController@removeFiles')->middleware('checkClientActive');
    Route::get('get-tech-components', 'TechnologyController@getTechnologyComponents');
    Route::get('get-tech-partner', 'TechnologyController@getTechnologyPartner');
    Route::get('get-tech-location', 'TechnologyController@getTechnologyLocation');
    Route::get('get-tech-history', 'TechnologyController@getTechnologyHistory');
    Route::post('update-tech-status', 'TechnologyController@updateTechStatus')->middleware('checkClientActive');
    Route::post('tech-hierarchy', 'TechnologyController@techHierarchy');
    Route::get('search-tech-hierarchy', 'TechnologyController@searchTechHierarchy');
    Route::get('get-tech-type', 'TechnologyController@getTechType');
    Route::get('get-brands-list', 'TechnologyController@getBrandsList');
    Route::get('get-partners-list', 'TechnologyController@getPartnersList');
    Route::get('get-locations-list', 'TechnologyController@getLocationsList');
    Route::get('get-statuses-list', 'TechnologyController@getStatusesList');
    Route::post('add-message', 'TechnologyController@addMessage')->middleware('checkClientActive');
    Route::post('change-message-status', 'TechnologyController@changeMessageStatus')->middleware('checkClientActive');
    Route::get('message-recipients', 'TechnologyController@getMessageRecipients');
    Route::get('messages', 'TechnologyController@getMessages');
    Route::get('technology-count', 'TechnologyController@getTechCount');
    Route::get('cost-type', 'TechnologyController@costType');
    Route::get('payment-type', 'TechnologyController@paymentType');
    Route::get('get-tech-parents', 'TechnologyController@getTechnologyParents');
    Route::get('check-brand-deactivate-remove', 'TechnologyController@checkBrandRemovedOrDeactivated');
    Route::post('deactivate-remove-brand', 'TechnologyController@deactivateOrRemoveBrand')
      ->middleware('checkClientActive');
    Route::get('check-product-deactivate-remove', 'TechnologyController@checkProductRemovedOrDeactivated');
    Route::post('deactivate-remove-product', 'TechnologyController@deactivateOrRemoveProduct')
      ->middleware('checkClientActive');
    Route::post('technology-data-export', 'TechnologyController@exportData')->middleware('checkClientActive');
    Route::post('link-tech', 'TechnologyController@linkTech')->middleware('checkClientActive');
    Route::post('delink-tech', 'TechnologyController@delinkTech')->middleware('checkClientActive');
    Route::post('getItemTechId', 'TechnologyController@getItemTechId');
    Route::post('get-asset-validate', 'TechnologyController@getAssetValidate');
    Route::post('asset-status', 'TechnologyController@updateAssetStatus')->middleware('checkClientActive');
    Route::post('restore-assets', 'TechnologyController@restoreAssets')->middleware('checkClientActive');
    Route::post('it-performance-summary', 'ITPerformanceController@getITperformanceData')
      ->middleware('checkClientActive');
    Route::post('export-it-sheet', 'ITPerformanceController@exportITSheetData')->middleware('checkClientActive');

    // qr-code routes
    Route::prefix('downloads')->group(function () {
        Route::post('generate-qr', [TechnologyController::class, 'generateQr'])->middleware('checkClientActive');
        Route::post('get-asset-qr', [TechnologyController::class, 'getAssetQr'])->middleware('checkClientActive');

    });

    // qr-code scan route for mobile app
    Route::prefix('scan')->group(function () {
      Route::post('scan-asset-detail', [TechnologyController::class, 'scanQr'])->middleware('checkClientActive');
    });

/*-------------------------------Cost Module Apis-------------------------------------*/

    Route::get('technology-cost-type', 'TechnologyController@getTechCostType');
    Route::get('technology-payment-type', 'TechnologyController@getPaymentType');
    Route::get('technology-payment-period', 'TechnologyController@getPaymentPeriod');
    Route::get('technology-buget-payment', 'TechnologyController@getTechBugetPayment');
    Route::get('technology-expense-type', 'TechnologyController@getTechExpenseType');
    Route::get('technology-cost-attributes', 'TechnologyController@getTechCostAttributes');
    Route::get('technology-payment-partner', 'TechnologyController@getPaymentPartner');
    Route::get('technology-payment-partner', 'TechnologyController@getPaymentPartner');

  /*----------------------------- Data wizard bulk edit APIs --------------------------*/
    Route::post('sort-bulk-assets', 'TechnologyController@sortBulkEditTech')->middleware('checkClientActive');
    Route::post('validate-edit-assets', 'TechnologyController@validateEditAssets')->middleware('checkClientActive');
    Route::post('update-edit-assets', 'TechnologyController@updateBulkEditedAssets')->middleware('checkClientActive');
    Route::post('bulk-assets', 'TechnologyController@bulkAssets')->middleware('checkClientActive');


  /*-------------------------------Notification Apis-------------------------------------*/
    Route::get('get-tech-notification', 'TechnologyController@getTechNotification');
    Route::get('get-subscription-notification', 'PaymentController@getSubscriptionNotification');

  /* -------------------------------Data wizard apis ------------------------------------ */
    Route::post('validate-product-data', 'TechnologyController@validateProductData')->middleware('checkClientActive');
    Route::post('create-template', 'TechnologyController@createTemplate')->middleware('checkClientActive');

    Route::post('create-bulk-assets', [TechnologyControllerV8::class, 'createAssets'])->middleware('checkClientActive');
    Route::get('check-meta-status/{id}', [TechnologyControllerV8::class, 'checkProcessStatus'])->middleware('checkClientActive');
    Route::post('validate-assets-data', 'TechnologyController@validateAssets')->middleware('checkClientActive');
    Route::post('create-components-template', 'TechnologyController@createComponentsTemplate')
      ->middleware('checkClientActive');
    Route::post('associate-child-parent-assets', 'TechnologyController@associateComponentsWithAssets')
      ->middleware('checkClientActive');
    Route::post('validate-component-data', 'TechnologyController@ValidateComponentData')
      ->middleware('checkClientActive');
    Route::post('progress-bar', 'TechnologyController@getProgressBar');
    Route::get('download-template', [BulkUploadController::class, 'downloadTemplate']);
    Route::post('/{module}/upload-bulk', [BulkUploadController::class, 'upload']);
    Route::post('default-renewal-years', 'OrganizationController@saveDefaultRenewalYear');
    Route::get('default-renewal-years', 'OrganizationController@getDefaultRenewalYears');
    Route::get('renewal-years/by-tech-type-and-group', 'OrganizationController@getRenewalYearsByTechTypeAndGroup');

  /*-------------------------------Payment Gateway Api-----------------------------------*/
    Route::prefix('subscription')->group(function () {
        Route::get('asset-range', 'PaymentController@assetRange');
        Route::get('subscription-limit-exceeded', 'PaymentController@limitExceedEmail');
        Route::post('cancel-subscription', 'PaymentController@cancelSubscription')->middleware('checkClientActive');
        Route::post('upgrade-downgrade', 'PaymentController@upgradeOrDowngrade')->middleware('checkClientActive');
        Route::get('get-billing-info', 'PaymentController@getBillingInfo');
        Route::post('plan', 'PaymentController@plan');
        Route::get('invoice-history', 'PaymentController@getInvoiceHistory');
        Route::post('update-billing-address', 'PaymentController@updateBillingAddress');
        Route::get('get-invoice-history', 'PaymentController@GetInvoiceHistory');
        Route::get('get-invoice', 'PaymentController@getInvoice');
        Route::get('get-basic-assets', 'PaymentController@getBasicAssets');
        Route::get('get-cancel-count', 'PaymentController@getCancelCount');
        Route::get('invoices', 'PaymentController@fetchInvoice');
        Route::put('invoices/{id}', 'PaymentController@payInvoice');
        Route::post('invoices', 'PaymentController@createInvoice');

        /*-------------------------------- Cards APIs ----------------------------------*/
        Route::prefix('card')->group(function () {
          Route::get('/', 'PaymentController@getCards');
          Route::post('/', 'PaymentController@addCard')->middleware('checkClientActive');
          Route::delete('/{id}', 'PaymentController@removeCard')->middleware('checkClientActive');
          Route::patch('/{id}', 'PaymentController@updateCard')->middleware('checkClientActive');
        });
    });

  /*-------------------------------Enable and Disable Two Factor Auth -------------*/
    Route::post('update-two-factor', 'RegisterController@updateTwoFactor')->middleware('checkClientActive');

  /*------------------------------- Contracts Api ---------------------------------*/
      Route::prefix('contract')->group(function () {
        Route::get('get-contract-type', 'ContractController@getContractType');
        Route::get('get-contract-with', 'ContractController@getContractWith');
        Route::get('get-brands', 'ContractController@getBrands');
        Route::get('get-locations', 'ContractController@getLocations');
        Route::post('get-technologies', 'ContractController@getTechnologies');
        Route::get('get-permissions', 'ContractController@getPermissions');
        Route::get('get-contacts', 'ContractController@getContacts');
        Route::post('read-contract', 'ContractController@readContract');
        Route::get('get-contract-terms', 'ContractController@getContractTerms');
        Route::get('get-partner-details', 'ContractController@getPartnerDetails');
        Route::post('get-tech-list', 'ContractController@getTechList');
        Route::post('create-contract', 'ContractController@createContract')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('generate-contract', 'ContractController@generateContract')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('get-brand-by-id', 'ContractController@getBrandById');

        Route::get('get-my-contract', 'ContractController@getMyContract');
        Route::get('get-client-roles', 'ContractController@getClientRoles');
        Route::get('get-contract-location-sidebar', 'ContractController@getContractLocationSidebar');
        Route::get('get-contract-status', 'ContractController@getContractStatus');
        Route::post('get-contract-listing', 'ContractController@getContractListing');
        Route::post('check-contract-exists', 'ContractController@checkContractExists')
          ->middleware('RestrictContractIfAccountSuspended');
        Route::post('check-contact-exists', 'ContractController@checkContactExists');
        Route::get('get-contract-details', 'ContractController@getContractDetails');
        Route::get('download-contract-pdf/{ContarctId}', 'ContractController@downloadContractPdf');
        Route::get('fetch-contract-details', 'ContractController@fetchContractDetails');
        Route::post('update-contract-status', 'ContractController@updateContractStatus')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::get('download-terms-pdf', 'ContractController@downloadTermsPdf');
        Route::post('locations', 'ContractController@findLocation');
        Route::put('cancel-contract', 'ContractController@cancelContract')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('withdraw-cancel-request', 'ContractController@withdrawCancellationRequest')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('accept-cancel-request', 'ContractController@acceptCancellationRequest')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('cancel-pending-contract', 'ContractController@cancelPendingContract')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('get-contract-company-user-list', 'ContractController@getContractCompanyUserList');
        Route::delete('generated-contract', 'ContractController@removeGeneratedContract')
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::get('contract-updates', 'ContractController@contractStatusUpdates');
      });

    /** --------------------------------------Messages APIs------------------------------ */
      Route::prefix('message')->group(function () {
          Route::post('compose-reply', 'MessageController@composeReplyMessage')->middleware('checkClientActive');
          Route::post('inbox', 'MessageController@inboxMessageList');
          Route::post('sent', 'MessageController@sentMessageList');
          Route::post('contracts', 'MessageController@getContracts');
          Route::post('assets', 'MessageController@getAssets');
          Route::post('recipients', 'MessageController@getRecipients');
          Route::post('remove', 'MessageController@removeMessage')->middleware('checkClientActive');
          Route::post('flag', 'MessageController@flagMessage')->middleware('checkClientActive');
          Route::get('details', 'MessageController@messageDetails');
          Route::post('update-status', 'MessageController@updateMessageStatus')->middleware('checkClientActive');
          Route::post('read-msg', 'MessageController@readMessage');
          Route::post('invite-partner-contact', 'MessageController@sendInvitationEmail');
      });

    // dashboard Routes also moved to package

    // moved account routes from api

    // Manufacturer routes has been added.
    Route::prefix('end-user')->group(function () {
        Route::post('shared-technology', [TechnologyController::class, 'sharedAssets']);
        Route::post('asset-location-data', [TechnologyController::class, 'assetLocationData']);
        Route::post('business-shared-assets', [TechnologyController::class, 'businessSharedAssets']);
        Route::post('product-location-assets', [TechnologyController::class, 'productLocation']);
        Route::post('asset-data-by-group', [TechnologyController::class, 'assetDataByGroup']);
        Route::post('assets-filter-country-state-city',
          [TechnologyController::class, 'getAssetsFilterByStateCityCountry']);
        Route::post('shared-products-list', [TechnologyController::class, 'searchProductsSharedWithManufacturers']);
        Route::post('shared-tech-group-list', [TechnologyController::class, 'searchTechGroupsSharedWithManufacturers']);
        Route::get('get-brands-list', [TechnologyController::class, 'getPratnerBrandsList']);
        Route::post('get-shared-products-list', [TechnologyController::class, 'getSharedProductsList']);
        Route::post('partner-location-data', [TechnologyController::class, 'partnerLocationData']);
        Route::post('filter-assets-list-by-tech-group', [TechnologyController::class, 'filterAssetsListByTechGroup']);
    });

    /*--------------------------------- Aithentic Agent APIs ----------------------------------------*/
    Route::get('download-agent', [OCSAgentController::class, 'generateExecutable']);
    Route::prefix('aad')->group(function () {
      Route::post('fetch-assets', [OCSAgentController::class, 'fetchAssets']);
      Route::get('aad-filters', [OCSAgentController::class, 'ocsFilters']);
      Route::post('match-assets', [OCSAgentController::class, 'matchAssets']);
      Route::post('hardware-details', [OCSAgentController::class, 'getHardwareDetails']);
      Route::post('software-details', [OCSAgentController::class, 'getSoftwareDetails']);
      Route::post('network-details', [OCSAgentController::class, 'getNetworkDetails']);
      Route::post('devices-details', [OCSAgentController::class, 'getDevicesDetails']);
      Route::get('products', [OCSAgentController::class, 'createdAssetProducts']);
      Route::get('agent-and-assets', [OCSAgentController::class, 'agentsAndAssets']);
      Route::post('discovered-assets', [OCSAgentController::class, 'fetchDiscoveredAssetsListing']);
      Route::get('discovered-asset-details', [OCSAgentController::class, 'getDiscoveredAssetDetails']);
      Route::post('cve-reporting', [OCSAgentController::class, 'fetchCVEDataReporting']);
      Route::post('software-cve-reporting', [OCSAgentController::class, 'fetchSoftwareCVEDataReporting']);
      Route::post('auto-created-assets', [OCSAgentController::class, 'getAutoCreatedAssets']);
      Route::get('brands', [OCSAgentController::class, 'createdAssetBrands']);
      Route::get('departments', [OCSAgentController::class, 'createdAssetDepartments']);
      Route::get('locations', [OCSAgentController::class, 'createdAssetLocations']);
      Route::post('fetch-assets/sub-data', [OCSAgentController::class, 'fetchAssetsSubData']);
      Route::post('fetch-assets/auto-matched', [OCSAgentController::class, 'fetchAutoMatchedData']);
      Route::post('unmatch-assets', [OCSAgentController::class, 'unMatchAssets']);
      Route::post('asset-matching', [OCSAgentController::class, 'createMatchedAssets']);
    });

    /*--------------------------------- Subscription Connectors -------------------------------------*/
    Route::prefix('connectors')->group(function() {
      Route::get('product-list', [SubscriptionConnectorsController::class, 'productList']);
      Route::get('product-details', [SubscriptionConnectorsController::class, 'productDetails']);
      Route::post('create-tech-m365', [SubscriptionConnectorsController::class, 'createTechForM365']);
      Route::get('asset', [SubscriptionConnectorsController::class, 'checkAssetConnected']);
      Route::get('brand-report', [ConnectorReportController::class, 'brandReport']);
      Route::post('product-report', [ConnectorReportController::class, 'productReport']);
      Route::post('user-report', [ConnectorReportController::class, 'userReport']);
      Route::get('subscription-info', [ConnectorReportController::class, 'getSubscriptionInfo']);
      Route::get('subscription-product-info', [ConnectorReportController::class, 'getSubscriptionProductInfo']);
      Route::post('subscription-user-info', [ConnectorReportController::class, 'getSubscriptionUserInfo']);
      Route::post('asset-list', [ConnectorReportController::class, 'getAssetList']);
      Route::post('tanium-report', [ConnectorReportController::class, 'getTaniumReport']);
      Route::post('', [SubscriptionConnectorsController::class, 'createNewConnection']);
      Route::put('', [SubscriptionConnectorsController::class, 'updateNewConnection']);
    });

    /**----------------------------- -Reports Dashboard routes -------------------------------------*/
    Route::prefix('reports')->group(function() {
      Route::get('key-data', [ReportsController::class, 'keyData']);
      Route::get('tech-types-data', [ReportsController::class, 'techTypesData']);
      Route::get('alert-filters', [ReportsController::class, 'getAlertFilters']);
      Route::post('alerts-data', [ReportsController::class, 'alertsData']);
      Route::get('modules-data', [ReportsController::class, 'getModulesData']);
      Route::post('item-tech-logs', [ReportsController::class, 'getItemTechLogs']);
      Route::get('grid-state', [ReportsController::class, 'getUserGridState']);
      Route::post('grid-state', [ReportsController::class, 'saveUserGridState']);
    });

    /**----------------------------- -Reports Dashboard routes -------------------------------------*/
    Route::prefix('management-console')->group(function() {
      Route::get('current-quarter', [ManagementConsole::class, 'getCurrentQuarter']);
      Route::get('renewals-overview', [ManagementConsole::class, 'renewalsOverview']);
      Route::get('budget-overview', [ManagementConsole::class, 'getBudgetOverview']);
      Route::post('get-tech-listing', [ManagementConsole::class, 'getTechListing']);
      Route::get('subscription-overview', [ManagementConsole::class, 'subscriptionOverview']);
      Route::get('contracts-license', [ManagementConsole::class, 'getContractAndLicense']);
      Route::get('contract-license-dropdown', [ManagementConsole::class, 'getContractAndLicenseDropdown']);
    });

    /**---------------------------------------CCM Reports------------------------------------------- */
    Route::prefix('ccm')->group(function() {
      Route::get('services', [CCMController::class, 'services']);
      Route::get('accounts', [CCMController::class, 'accounts']);
      Route::get('categories', [CCMController::class, 'categories']);
      Route::get('tags', [CCMController::class, 'tags']);
      Route::get('regions', [CCMController::class, 'regions']);
      Route::get('summary-metrics', [CCMController::class, 'summaryMetrics']);
      Route::get('total-cost', [CCMController::class, 'totalCost']);
      Route::get('period-groupby', [CCMController::class, 'periodAndGroupBy']);
      Route::get('overall-cost-distribution', [CCMController::class, 'overallCostDistribution']);
      Route::get('cost-breakdown', [CCMController::class, 'costBreakdown']);
      Route::get('cost-distribution', [CCMController::class, 'costDistribution']);
      Route::get('min-date', [CCMController::class, 'minDate']);
    });

    /**---------------------------------------Technolgy Advanced View------------------------------------------- */
    Route::prefix('technology')->group(function() {
        Route::post('advanced-view', [AdvancedViewController::class, 'getAddedTechListing'])->middleware('checkClientActive');
        Route::post('export-advanced-view', [AdvancedViewController::class, 'exportTechnologyAdvancedView'])->middleware('checkClientActive');
    });

    /**---------------------------------------Software Monitor Module------------------------------------------- */
    Route::prefix('software-monitor')->group(function() {
        Route::get('cve-reporting', [SoftwareMonitorController::class, 'getCveReporting']);
        Route::get('installed-devices', [SoftwareMonitorController::class, 'getInstalledDevices']);
        Route::get('license-overused', [SoftwareMonitorController::class, 'getLicenseOverused']);
        Route::get('license-underused', [SoftwareMonitorController::class, 'getLicenseUnderused']);
        Route::get('software-obsolescence', [SoftwareMonitorController::class, 'getSofwareObsolescence']);
        Route::post('tech-listing', [SoftwareMonitorController::class, 'getTechListing']);
        Route::get('export', [SoftwareMonitorController::class, 'exportSofwareMonitorChart']);
    });

    /**---------------------------------------Asset Matching Dashboard------------------------------------------- */
    Route::prefix('amd')->group(function() {
        Route::get('summary', [AMDController::class, 'getAssetsMatchingSummary']);
        Route::get('comparison-summary', [AMDController::class, 'getAssetsComparisonSummary']);
        Route::post('match-unmatch-summary', [AMDController::class, 'getAssetsMatchingUnmatchingSummary']);
        Route::get('match-unmatch-details', [AMDController::class, 'getAssetsMatchingUnmatchingDetails']);
    });
});

Route::get('v7/download-files', 'api\v7\TechnologyController@downloadFiles');
// get asset QR.
Route::get('v7/asset-qrcodes', [TechnologyController::class, 'getAssetQr']);

/*--------------------------------- Asset discovery agent alert API ----------------------------------------*/
Route::prefix('v7')->namespace('api\v7')->group(function () {
  Route::prefix('aad')->group(function () {
    Route::get('tag-insertion', [OCSAgentController::class, 'insertTagValue']);
    Route::get('tag-validation', [OCSAgentController::class, 'validateTagValue']);
    Route::get('generate-alerts', [OCSAgentController::class, 'generateAlertAndUpdateTag']);
    Route::get('downloads', [OCSAgentController::class, 'aadDownloadFiles']);
  });
});

/** create subscription asset from SIP end */
Route::post('v7/connectors/subscription-asset', [SubscriptionConnectorsController::class, 'createSubscriptionAssets']);

/** asset-budget API to be used by Umer */
Route::get('v7/asset-budget', [TechnologyController::class, 'assetBudget']);

// message version 2 initialization
// not used
Route::middleware('auth:api')->prefix('v2')->namespace('api\v2')->group(function () {
    Route::prefix('message')->group(function () {
        Route::post('message-inbox', [MessageController::class, 'mount']);
    });
});


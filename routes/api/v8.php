<?php

use App\Http\Controllers\api\v8\AuthController;
use App\Http\Controllers\api\v8\LocationController;
use App\Http\Controllers\api\v8\ManagementConsole;
use App\Http\Controllers\api\v8\OCSAgentController;
use App\Http\Controllers\api\v8\OrganizationController;
use App\Http\Controllers\api\v8\PartnerController;
use App\Http\Controllers\api\v8\PaymentController;
use App\Http\Controllers\api\v8\ReportsController;
use App\Http\Controllers\api\v8\SettingController;
use App\Http\Controllers\api\v8\SubscriptionConnectorsController;
use App\Http\Controllers\api\v8\ConnectorReportController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\v8\MessageController;
use App\Http\Controllers\api\v8\ForgetPasswordController;
use App\Http\Controllers\api\v8\AdvancedViewController;
use App\Http\Controllers\api\v8\AMDController;
use App\Http\Controllers\api\v8\AssistanceController;
use App\Http\Controllers\api\v8\BulkUploadController;
use App\Http\Controllers\api\v8\CCMController;
use App\Http\Controllers\api\v8\ContractController;
use App\Http\Controllers\api\v8\ITPerformanceController;
use App\Http\Controllers\api\v8\SoftwareMonitorController;
use App\Http\Controllers\api\v8\TechnologyController;
use App\Http\Controllers\api\v8\RegisterController;
use App\Http\Controllers\api\v8\TeamController;
use App\Http\Controllers\api\v8\CostSavingController;
use App\Http\Controllers\api\v8\AADController;
use App\Http\Controllers\api\v8\SuggestedMatchController;
use App\Http\Controllers\api\v8\StressDashboardController;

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

Route::prefix('v8')->namespace('api\v8')->group(function () {


    Route::post('register', [RegisterController::class, 'register']);
    Route::get('client-roles', [RegisterController::class, 'getClientRoles']);
    Route::post('send-otp', [RegisterController::class, 'sendOtp']);
    Route::post('verify-otp', [RegisterController::class, 'VerifyOtp']);
    Route::get('verify/{id}', [RegisterController::class, 'Verify'])->name('login-v8');
    Route::post('update-email', [RegisterController::class, 'UpdateEmail']);
    Route::post('create-account', [RegisterController::class, 'CreateAccount']);
    Route::post('resend-email', [RegisterController::class, 'ResendEmail']);
    Route::post('client-exists-email', [RegisterController::class, 'clientExistsMail']);
    Route::put('client-domains', [RegisterController::class, 'updateCleintDomains']);
    Route::get('brand-product', [TechnologyController::class, 'getBrandQuery']);
    Route::post('unlink-matched-assets', [OCSAgentController::class, 'unlinkMatchedAssets']);
    Route::post('disconnect-connector', [SettingController::class, 'disconnectSubscriptionConnector']);
    Route::post('connector-alerts', [SubscriptionConnectorsController::class, 'connectorAlerts']);
    Route::post('connector-status', [SubscriptionConnectorsController::class, 'connectorStatus']);
    Route::get('scheduler-info',[SubscriptionConnectorsController::class, 'getSchedulerInfo']);

/*------------------------------- Country State City-----------------------------------------*/
    Route::get('country-states-cities', [SettingController::class, 'getCountriesStatesCities']);
    Route::post('country-states-cities-multiple', [SettingController::class, 'getCountriesStatesCities']);

/*------------------------------- Link Expire -----------------------------------------*/
    Route::post('check-link-expired', [RegisterController::class, 'linkExpired']);
    Route::post('resend-link', [RegisterController::class, 'resendLink']);

/*-------------------------------Login-Logout Api's---------------------------------------*/
    //api to be used in mobile interface
    Route::post('mobile-login', [AuthController::class, 'mobileLogin']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('checkClientActive');
});


/*--------------------------Forget-Password Api's-------------------------------------*/
Route::post('v8/forget-password', [ForgetPasswordController::class, 'postEmail']);
Route::post('v8/reset-password', [ForgetPasswordController::class, 'updatePassword']);

/*-------------------------------Assistance Api's---------------------------------------*/
Route::post('v8/create-assistance', [AssistanceController::class, 'create']);

/**------------------------------Update Subscription table with webhook ----------------------------- */
Route::post('v8/stripe-webhook', [PaymentController::class, 'updateSubscription']);

/*-------------------------------Member Type Api's---------------------------------------*/
Route::get('getmembertype', [RegisterController::class, 'MemberType']);

Route::middleware('auth:api')->prefix('v8')->namespace('api\v8')->group(function () {

    Route::post('auth-client', [AuthController::class, 'login']);

    //get-authenticated-user api will be deprecated
    Route::get('get-authenticated-user', [AuthController::class, 'getAuthUser']);

    Route::prefix('auth-info')->group(function () {
        Route::get('user', [AuthController::class, 'user']);
        Route::get('company', [AuthController::class, 'company']);
        Route::get('subscription', [AuthController::class, 'subscription']);
        Route::get('permission', [AuthController::class, 'permission']);
        Route::get('other', [AuthController::class, 'otherInfo']);
    });

    /*-------------------------------Profile Api's---------------------------------------*/
    Route::post('profile', [RegisterController::class, 'SaveProfile'])->middleware('checkClientActive');
    Route::post('update-password', [RegisterController::class, 'updatePassword'])->middleware('checkClientActive');
    Route::get('get-time-zones', [RegisterController::class, 'getTimeZones']);
    Route::get('get-languages', [RegisterController::class, 'getLanguages']);
    Route::get('get-date-formats', [RegisterController::class, 'getDateFormats']);
    Route::get('get-currencies', [RegisterController::class, 'getCurrencies']);
    Route::post('update-company-image', [RegisterController::class, 'updateCompanyImage'])->middleware('checkClientActive');
    Route::get('company-business-url', [RegisterController::class, 'getDomains']);
    Route::get('check-business-url-used', [RegisterController::class, 'checkDomainUsed'])->middleware('checkClientActive');
    Route::post('create-update-business-url', [RegisterController::class, 'createUpdateDomains'])->middleware('checkClientActive');
    Route::get('get-timezone-applied', [RegisterController::class, 'getTzApplied']);
    Route::get('dynamic-attributes', [TechnologyController::class, 'getDynamicAttributes']);

    /*-------------------------------Location Api's---------------------------------------*/
        Route::prefix('location')->group(function () {
                Route::post('save-update', [LocationController::class, 'storeOrUpdate'])->middleware('checkClientActive');
                Route::post('delete', [LocationController::class, 'delete'])->middleware('checkClientActive');
                Route::post('list', [LocationController::class,'getLocation']);
                Route::get('dropdown', [LocationController::class, 'getLocationForDropdown']);
                Route::get('find', [LocationController::class, 'find']);
                Route::get('group', [LocationController::class, 'getLocationGroupedByName']);
                Route::post('asc-order', [LocationController::class, 'getLocationInAscDescOrder']);
                Route::post('filter-country-state-city', [LocationController::class, 'getLocationFilterCountryStateCity']);
                Route::post('filter-name', [LocationController::class, 'getLocationNames']);
                Route::post('export-data', [LocationController::class, 'exportData'])->middleware('checkClientActive');
                Route::post('validate-bulk-locations', [LocationController::class, 'validateBulkLocations'])->middleware('checkClientActive');
                Route::post('insert-bulk-locations', [LocationController::class, 'insertBulkLocations'])->middleware('checkClientActive');
                Route::post('activate-deactivate', [LocationController::class, 'activateDeactivateLocation'])->middleware('checkClientActive');
                Route::post('delete-IPSubnet',[LocationController::class, 'deleteIPSubnet'])->middleware('checkClientActive');
                Route::get('location-hierarchy-dropdown',[LocationController::class, 'locationHierarchyDropdown'])->middleware('checkClientActive');
                Route::post('get-location-hierarchy',[LocationController::class, 'getlocationHierarchy'])->middleware('checkClientActive');
        });

    /*-------------------------------Partner Api's---------------------------------------*/
        Route::prefix('partner')->group(function () {
                Route::get('get-business-names', [PartnerController::class, 'getBusinessNames']);
                Route::get('get-business-url', [PartnerController::class, 'getBusinessUrls']);
                Route::get('get-address-list', [PartnerController::class, 'getAddressList']);
                Route::get('get-countries-list', [PartnerController::class, 'getCountriesList']);
                Route::get('get-contact-list', [PartnerController::class, 'getContactList']);
                Route::get('get-location-list', [PartnerController::class, 'getLocationList']);
                Route::post('save-update', [PartnerController::class, 'storeOrUpdate'])->middleware('checkClientActive');
                Route::post('create-update-address', [PartnerController::class, 'createOrUpdateAddress'])->middleware('checkClientActive');
                Route::post('create-update-contact', [PartnerController::class, 'createOrUpdateContact'])->middleware('checkClientActive');
                Route::post('delete-address', [PartnerController::class, 'deleteAddress'])->middleware('checkClientActive');
                Route::get('check-contact-delete', [PartnerController::class, 'checkContactCanBeDel'])->middleware('checkClientActive');
                Route::post('delete-contact', [PartnerController::class, 'deleteContact'])->middleware('checkClientActive');
                Route::get('get-added-addresses', [PartnerController::class, 'getAddedAddressList']);
                Route::get('get-added-contacts', [PartnerController::class, 'getAddedContacts']);
                Route::post('delete-activate-deactivate', [PartnerController::class, 'deleteActivateDeactivate'])->middleware('checkClientActive');
                Route::get('get-partner', [PartnerController::class, 'getPartner']);
                Route::get('find', [PartnerController::class, 'find']);
                Route::post('group', [PartnerController::class, 'getPartnerGroupedByName']);
                Route::post('asc-order', [PartnerController::class, 'getPartnerInAscDescOrder']);
                Route::post('inactive-active', [PartnerController::class, 'inactiveActivePartner'])->middleware('checkClientActive');
                Route::post('status', [PartnerController::class, 'getPartnerAccStatus']);
                Route::post('get-partner-list', [PartnerController::class, 'getPartnersList']);
                Route::get('check-contact-exists', [PartnerController::class, 'checkContactExists']);
                Route::post('partner-detail-export', [PartnerController::class, 'partnerDetailExport'])->middleware('checkClientActive');
                Route::post('partner-export-list', [PartnerController::class, 'partnerListExport'])->middleware('checkClientActive');
                Route::post('partner-detail-export', [PartnerController::class, 'partnerDetailExport'])->middleware('checkClientActive');
                Route::post('validate-address', [PartnerController::class, 'validateAddress'])->middleware('checkClientActive');
                Route::post('validate-contact', [PartnerController::class, 'validateContact'])->middleware('checkClientActive');
                Route::post('create', [PartnerController::class, 'createPartnerByAPI']); //For olivia's use
        });

    /*-------------------------------Team Member Api's---------------------------------------*/
        Route::prefix('team-member')->group(function () {
                Route::post('save-update', [TeamController::class, 'storeOrUpdate'])->middleware('checkClientActive');
                Route::delete('delete', [TeamController::class, 'delete'])->middleware('checkClientActive');
                Route::get('', [TeamController::class, 'getTeamMember']);
                Route::get('find', [TeamController::class, 'find']);
                Route::get('location', [TeamController::class, 'getTeamMemberLocation']); //NOT IN USE ANYMORE
                Route::get('status', [TeamController::class, 'getTeamMemberAccStatus']);
                Route::post('activate-deactivate', [TeamController::class, 'activiateDeactiviateTeamMember'])->middleware('checkClientActive');
                Route::get('permission', [TeamController::class, 'getTeamMemberPermission']);
                Route::post('asc-order', [TeamController::class, 'getTeamMemberInAscDescOrder']);
                Route::post('assinged-users', [TeamController::class, 'assignedUsers']);
                Route::post('update-assigned-users', [TeamController::class, 'updateAssignedUsers'])->middleware('checkClientActive');
                Route::post('delete-assigned-users', [TeamController::class, 'deleteAssignedUsers'])->middleware('checkClientActive');
                Route::post('validate-bulk', [TeamController::class, 'validateBulk'])->middleware('checkClientActive');
                Route::post('create-bulk', [TeamController::class, 'createBulk'])->middleware('checkClientActive');
                Route::put('resend-invite', [TeamController::class, 'resendTeamMemberInvite'])->middleware('checkClientActive');
                Route::post('assigned-users/validate', [TeamController::class, 'validateBulkAssignedUsers'])->middleware('checkClientActive');
                Route::post('assigned-users', [TeamController::class, 'insertBulkAssignedUsers'])->middleware('checkClientActive');
                Route::get('asset-history', [TeamController::class, 'getAssetHistory'])->middleware('checkClientActive');
                Route::get('location-filter', [TeamController::class, 'getlocations'])->middleware('checkClientActive');
        });

    /*-------------------------------Alert Api's---------------------------------------*/
        // move to package alert
        // Route::post('addteammember', 'TeamController@Create');
        // Route::delete('deleteteammember/{id}', 'TeamController@Delete');
        Route::get('functions', [SettingController::class, 'getFunction']);
        Route::get('user-roles', [SettingController::class, 'getUserRoles']);
        Route::get('status', [SettingController::class, 'getPartnerOrUserStatus']);
});

/*-------------------------------Privacy Policy and Terms and Condition Api ---------------*/
Route::prefix('v8')->namespace('api\v8')->group(function () {
    Route::get('privacy-policy', [SettingController::class, 'getPrivacyPolicy']);
    Route::get('terms-and-condition', [SettingController::class, 'getTermsAndConditions']);

  /*--------------------------------Update Profile Flag Api------------------------------*/
    Route::post('update-profile-flag', [RegisterController::class, 'UpdateProfileFlag'])->middleware('checkClientActive');

});

Route::middleware('auth:api')->prefix('v8')->namespace('api\v8')->group(function () {
  /*-------------------------------Suggested Articles Api------------------------------*/
    Route::get('get-suggested-articles', [SettingController::class, 'getSuggestedArticles']);
    Route::get('share-aithentic-experience', [RegisterController::class, 'shareAithenticExperience'])
      ->middleware('checkClientActive');

   /*-------------------------------INFOCONTEXT Api------------------------------*/
   Route::get('get-infocontext', [SettingController::class, 'getinfoContext']);

   Route::post('get-infocontext-updated', [SettingController::class, 'getinfoContextUpdated']);

    /*---------------------------------organization----------------------------------------*/
    Route::put('asset_config', [OrganizationController::class, 'assetConfig'])->middleware('checkClientActive');
    Route::get('pre-set-departments', [OrganizationController::class, 'getPresetDepartmentList']);
    Route::post('department', [OrganizationController::class, 'addDepartment'])->middleware('checkClientActive');
    Route::get('asset_config', [OrganizationController::class, 'getAssetConfig']);
    Route::get('departments/all', [OrganizationController::class, 'getPreSetAndCustomDepartments']);
    Route::post('departments', [OrganizationController::class, 'listingDepartments']);
    Route::post('departments/dropdown', [OrganizationController::class, 'getDepartmentsDropdown']);
    Route::post('department-hierarchy', [OrganizationController::class, 'getDepartmentHierarchy']);
    Route::put('department', [OrganizationController::class, 'editDepartment'])->middleware('checkClientActive');
    Route::get('department/{id}', [OrganizationController::class, 'getDepartmetById']);
    Route::delete('delete-department/{id}', [OrganizationController::class, 'destroyDepartment'])
      ->middleware('checkClientActive');
    Route::get('cost-centers', [OrganizationController::class, 'getCostCenterList']);
    Route::post('default-behaviour', [OrganizationController::class, 'saveDefaultBehaviours']);
    Route::get('default-behaviour', [OrganizationController::class, 'getDefaultBehaviours']);

    Route::get('notification-days', [OrganizationController::class, 'notificationDays']);
    Route::put('notification-days', [OrganizationController::class, 'updateNotificationDays'])->middleware('checkClientActive');
    Route::get('days-dropdown', [OrganizationController::class, 'getdaysDropdown']);
    Route::put('hardware-renewal-years', [OrganizationController::class, 'hardwareRenewalYears'])
      ->middleware('checkClientActive');

    Route::get('company-information', [OrganizationController::class, 'getOrganizationCompanyInfo']);
    Route::put('company-information', [OrganizationController::class, 'storeOrganizationCompanyInfo']);
    Route::get('get-industries', [OrganizationController::class, 'getIndustry']);

    Route::get('department/{clientId}/any', [OrganizationController::class, 'getDepartmentForAnyClient']);
    Route::put('brand-product', [OrganizationController::class, 'updateEndOfLife']);

    // Department Bulk Import
    Route::post('validate-bulk-departments',
      [OrganizationController::class, 'validateDepartmentBulkData'])
      ->middleware('checkClientActive');
    Route::post('insert-bulk-departments',
      [OrganizationController::class, 'insertBulkDepartment'])
      ->middleware('checkClientActive');

  /**------------------------------Technology apis-------------------------------------**/
    Route::get('brands', [TechnologyController::class, 'getBrands']);
    Route::post('product-list', [TechnologyController::class, 'getProductsListDropdown']);

    Route::get('get-brands-order-by-name', [TechnologyController::class, 'getBrandsOrderByName']);
    Route::get('product-attributes', [TechnologyController::class, 'getProductAttributes']);
    Route::get('filter-tech-group-list', [TechnologyController::class, 'getTechGroupList']);

    Route::post('brands', [TechnologyController::class, 'addBrand'])->middleware('checkClientActive');
    Route::put('brands', [TechnologyController::class, 'updateBrand'])->middleware('checkClientActive');

    Route::prefix('brand')->group(function () {
        Route::post('create-update-address', [TechnologyController::class, 'createOrUpdateAddress'])
          ->middleware('checkClientActive');
        Route::get('get-added-addresses', [TechnologyController::class, 'getAddedAddressList']);
        Route::get('get-brand', [TechnologyController::class, 'getBrandDetails']);
        Route::post('delete-address', [TechnologyController::class, 'deleteAddress'])->middleware('checkClientActive');
    });

    Route::get('search-brand', [TechnologyController::class, 'searchingBrand']);
    Route::get('products', [TechnologyController::class, 'getBrandProducts']);
    Route::post('view-products', [TechnologyController::class, 'viewProducts']);
    Route::post('count-products', [TechnologyController::class, 'countProducts']);
    Route::get('search-brand-name', [TechnologyController::class, 'searchingBrandByName']);
    Route::get('search-product-name', [TechnologyController::class, 'searchingProductByName']);
    Route::get('get-member-details', [TechnologyController::class, 'getMemberDetails']);
    Route::post('advance-product-search', [TechnologyController::class, 'getAdvanceProduct']);
    Route::post('view-brands', [TechnologyController::class, 'viewBrands']);
    Route::post('product', [TechnologyController::class, 'addUpdateProduct'])->middleware('checkClientActive');
    Route::post('validate-bulk-products', [TechnologyController::class, 'validateBulkProducts'])->middleware('checkClientActive');
    Route::post('insert-bulk-products', [TechnologyController::class, 'insertBulkProducts'])->middleware('checkClientActive');
    Route::put('product', [TechnologyController::class, 'addUpdateProduct'])->middleware('checkClientActive');
    Route::get('get-products-order-by-name', [TechnologyController::class, 'getProductsOrderByName']);
    Route::get('search-product', [TechnologyController::class, 'searchingProduct']);
    Route::get('product/{id}', [TechnologyController::class, 'getProductById']);
    Route::post('itemtech-update-message', [TechnologyController::class, 'itemtechUpdateMessage'])
      ->middleware('checkClientActive');

    Route::get('tech-groups', [TechnologyController::class, 'getTechGroups']);
    Route::get('tech-types', [TechnologyController::class, 'getTechTypes']);

    Route::get('get-life-cycle-status-list', [TechnologyController::class, 'getLifeCycleStatusList']);
    Route::get('get-department-list', [OrganizationController::class, 'getPreSetAndCustomDepartments']);
    Route::get('get-team-members-assignees-list', [TechnologyController::class, 'getTeamMembersAndAssignees']);
    Route::get('get-supplier-list', [TechnologyController::class, 'getSupplier']);
    Route::get('get-support-partner-list', [TechnologyController::class, 'getSupportPartner']);
    Route::get('search-team-members-assignees-list', [TechnologyController::class, 'searchTeamMembersAndAssignees']);
    Route::post('create-item-tech', [TechnologyController::class, 'createItemTech'])->middleware('checkClientActive');
    Route::put('item-partners', [TechnologyController::class, 'getItemPartners'])->middleware('checkClientActive');
    Route::post('create-assigned-member', [TechnologyController::class, 'createAssignedMember'])->middleware('checkClientActive');
    Route::post('upload-tech-files', [TechnologyController::class, 'uploadTechFiles'])->middleware('checkClientActive');
    Route::post('get-tech-listing', [TechnologyController::class, 'getAddedtechListing']);
    Route::put('edit-item-tech', [TechnologyController::class, 'editTechFiles'])->middleware('checkClientActive');
    Route::get('get-item-tech', [TechnologyController::class, 'getItemTech']);
    Route::get('change-asset-location', [TechnologyController::class, 'locationPopup']);
    Route::post('remove-tech-file', [TechnologyController::class, 'removeFiles'])->middleware('checkClientActive');
    Route::get('get-tech-components', [TechnologyController::class, 'getTechnologyComponents']);
    Route::get('get-tech-partner', [TechnologyController::class, 'getTechnologyPartner']);
    Route::get('get-tech-location', [TechnologyController::class, 'getTechnologyLocation']);
    Route::get('get-tech-history', [TechnologyController::class, 'getTechnologyHistory']);
    Route::post('update-tech-status', [TechnologyController::class, 'updateTechStatus'])->middleware('checkClientActive');
    Route::post('tech-hierarchy', [TechnologyController::class, 'techHierarchy']);
    Route::get('search-tech-hierarchy', [TechnologyController::class, 'searchTechHierarchy']);
    Route::get('get-tech-type', [TechnologyController::class, 'getTechType']);
    Route::get('get-brands-list', [TechnologyController::class, 'getBrandsList']);
    Route::get('get-partners-list', [TechnologyController::class, 'getPartnersList']);
    Route::get('get-locations-list', [TechnologyController::class, 'getLocationsList']);
    Route::get('get-statuses-list', [TechnologyController::class, 'getStatusesList']);
    Route::post('add-message', [TechnologyController::class, 'addMessage'])->middleware('checkClientActive');
    Route::post('change-message-status', [TechnologyController::class, 'changeMessageStatus'])->middleware('checkClientActive');
    Route::get('message-recipients', [TechnologyController::class, 'getMessageRecipients']);
    Route::get('messages', [TechnologyController::class, 'getMessages']);
    Route::get('technology-count', [TechnologyController::class, 'getTechCount']);
    Route::get('cost-type', [TechnologyController::class, 'costType']);
    Route::get('payment-type', [TechnologyController::class, 'paymentType']);
    Route::get('get-tech-parents', [TechnologyController::class, 'getTechnologyParents']);
    Route::get('check-brand-deactivate-remove', [TechnologyController::class, 'checkBrandRemovedOrDeactivated']);
    Route::post('deactivate-remove-brand', [TechnologyController::class, 'deactivateOrRemoveBrand'])->middleware('checkClientActive');
    Route::get('check-product-deactivate-remove', [TechnologyController::class, 'checkProductRemovedOrDeactivated']);
    Route::post('deactivate-remove-product', [TechnologyController::class, 'deactivateOrRemoveProduct'])->middleware('checkClientActive');
    Route::post('technology-data-export', [TechnologyController::class, 'exportData'])->middleware('checkClientActive');
    Route::post('link-tech', [TechnologyController::class, 'linkTech'])->middleware('checkClientActive');
    Route::post('delink-tech', [TechnologyController::class, 'delinkTech'])->middleware('checkClientActive');
    Route::post('getItemTechId', [TechnologyController::class, 'getItemTechId']);
    Route::post('get-asset-validate', [TechnologyController::class, 'getAssetValidate']);
    Route::post('asset-status', [TechnologyController::class, 'updateAssetStatus'])->middleware('checkClientActive');
    Route::post('restore-assets', [TechnologyController::class, 'restoreAssets'])->middleware('checkClientActive');
    Route::post('it-performance-summary', [ITPerformanceController::class, 'getITperformanceData'])->middleware('checkClientActive');
    Route::post('export-it-sheet', [ITPerformanceController::class, 'exportITSheetData'])->middleware('checkClientActive');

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

    Route::get('technology-cost-type', [TechnologyController::class, 'getTechCostType']);
    Route::get('technology-payment-type', [TechnologyController::class, 'getPaymentType']);
    Route::get('technology-payment-period', [TechnologyController::class, 'getPaymentPeriod']);
    Route::get('technology-buget-payment', [TechnologyController::class, 'getTechBugetPayment']);
    Route::get('technology-expense-type', [TechnologyController::class, 'getTechExpenseType']);
    Route::get('technology-cost-attributes', [TechnologyController::class, 'getTechCostAttributes']);
    Route::get('technology-payment-partner', [TechnologyController::class, 'getPaymentPartner']);
    Route::get('technology-payment-partner', [TechnologyController::class, 'getPaymentPartner']);

  /*----------------------------- Data wizard bulk edit APIs --------------------------*/
    Route::post('sort-bulk-assets', [TechnologyController::class, 'sortBulkEditTech'])->middleware('checkClientActive');
    Route::post('validate-edit-assets', [TechnologyController::class, 'validateEditAssets'])->middleware('checkClientActive');
    Route::post('update-edit-assets', [TechnologyController::class, 'updateBulkEditedAssets'])->middleware('checkClientActive');
    Route::post('bulk-assets', [TechnologyController::class, 'bulkAssets'])->middleware('checkClientActive');


  /*-------------------------------Notification Apis-------------------------------------*/
    Route::get('get-tech-notification', [TechnologyController::class, 'getTechNotification']);
    Route::get('get-subscription-notification', [PaymentController::class, 'getSubscriptionNotification']);

  /* -------------------------------Data wizard apis ------------------------------------ */
    Route::post('validate-product-data', [TechnologyController::class, 'validateProductData'])->middleware('checkClientActive');
    Route::post('create-template', [TechnologyController::class, 'createTemplate'])->middleware('checkClientActive');

    Route::post('create-bulk-assets', [TechnologyController::class, 'createAssets'])->middleware(['checkClientActive', 'checkUserRole']);
    Route::get('check-meta-status/{id}', [TechnologyController::class, 'checkProcessStatus'])->middleware('checkClientActive');
    Route::post('validate-assets-data', [TechnologyController::class, 'validateAssets'])->middleware('checkClientActive');
    Route::post('create-components-template', [TechnologyController::class, 'createComponentsTemplate'])->middleware('checkClientActive');
    Route::post('associate-child-parent-assets', [TechnologyController::class, 'associateComponentsWithAssets'])->middleware('checkClientActive');
    Route::post('validate-component-data', [TechnologyController::class, 'ValidateComponentData'])->middleware('checkClientActive');
    Route::post('progress-bar', [TechnologyController::class, 'getProgressBar']);
    Route::post('/{module}/upload-bulk', [BulkUploadController::class, 'upload']);
    Route::post('default-renewal-years', [OrganizationController::class, 'saveDefaultRenewalYear']);
    Route::get('default-renewal-years', [OrganizationController::class, 'getDefaultRenewalYears']);
    Route::get('renewal-years/by-tech-type-and-group', [OrganizationController::class, 'getRenewalYearsByTechTypeAndGroup']);

  /*-------------------------------Payment Gateway Api-----------------------------------*/
    Route::prefix('subscription')->group(function () {
        Route::get('asset-range', [PaymentController::class, 'assetRange']);
        Route::get('subscription-limit-exceeded', [PaymentController::class, 'limitExceedEmail']);
        Route::post('cancel-subscription', [PaymentController::class, 'cancelSubscription'])->middleware('checkClientActive');
        Route::post('upgrade-downgrade', [PaymentController::class, 'upgradeOrDowngrade'])->middleware('checkClientActive');
        Route::get('get-billing-info', [PaymentController::class, 'getBillingInfo']);
        Route::post('plan', [PaymentController::class, 'plan']);
        Route::get('plan-details', [PaymentController::class, 'planDetails']);
        Route::get('invoice-history', [PaymentController::class, 'getInvoiceHistory']);
        Route::post('update-billing-address', [PaymentController::class, 'updateBillingAddress']);
        Route::get('get-invoice-history', [PaymentController::class, 'GetInvoiceHistory']);
        Route::get('get-invoice', [PaymentController::class, 'getInvoice']);
        Route::get('get-basic-assets', [PaymentController::class, 'getBasicAssets']);
        Route::get('get-cancel-count', [PaymentController::class, 'getCancelCount']);
        Route::get('invoices', [PaymentController::class, 'fetchInvoice']);
        Route::put('invoices/{id}', [PaymentController::class, 'payInvoice']);
        Route::post('invoices', [PaymentController::class, 'createInvoice']);

        /*-------------------------------- Cards APIs ----------------------------------*/
        Route::prefix('card')->group(function () {
          Route::get('/', [PaymentController::class, 'getCards']);
          Route::post('/', [PaymentController::class, 'addCard'])->middleware('checkClientActive');
          Route::delete('/{id}', [PaymentController::class, 'removeCard'])->middleware('checkClientActive');
          Route::patch('/{id}', [PaymentController::class, 'updateCard'])->middleware('checkClientActive');
        });
    });

  /*-------------------------------Enable and Disable Two Factor Auth -------------*/
    Route::post('update-two-factor', [RegisterController::class, 'updateTwoFactor'])->middleware('checkClientActive');

  /*------------------------------- Contracts Api ---------------------------------*/
      Route::prefix('contract')->group(function () {
        Route::get('get-contract-type', [ContractController::class, 'getContractType']);
        Route::get('get-contract-with', [ContractController::class, 'getContractWith']);
        Route::get('get-brands', [ContractController::class, 'getBrands']);
        Route::get('get-locations', [ContractController::class, 'getLocations']);
        Route::post('get-technologies', [ContractController::class, 'getTechnologies']);
        Route::get('get-permissions', [ContractController::class, 'getPermissions']);
        Route::get('get-contacts', [ContractController::class, 'getContacts']);
        Route::post('read-contract', [ContractController::class, 'readContract']);
        Route::get('get-contract-terms', [ContractController::class, 'getContractTerms']);
        Route::get('get-partner-details', [ContractController::class, 'getPartnerDetails']);
        Route::post('get-tech-list', [ContractController::class, 'getTechList']);
        Route::post('create-contract', [ContractController::class, 'createContract'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('generate-contract', [ContractController::class, 'generateContract'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('get-brand-by-id', [ContractController::class, 'getBrandById']);

        Route::get('get-my-contract', [ContractController::class, 'getMyContract']);
        Route::get('get-client-roles', [ContractController::class, 'getClientRoles']);
        Route::get('get-contract-location-sidebar', [ContractController::class, 'getContractLocationSidebar']);
        Route::get('get-contract-status', [ContractController::class, 'getContractStatus']);
        Route::post('get-contract-listing', [ContractController::class, 'getContractListing']);
        Route::post('check-contract-exists', [ContractController::class, 'checkContractExists'])
          ->middleware('RestrictContractIfAccountSuspended');
        Route::post('check-contact-exists', [ContractController::class, 'checkContactExists']);
        Route::get('get-contract-details', [ContractController::class, 'getContractDetails']);
        Route::get('download-contract-pdf/{ContarctId}', [ContractController::class, 'downloadContractPdf']);
        Route::get('fetch-contract-details', [ContractController::class, 'fetchContractDetails']);
        Route::post('update-contract-status', [ContractController::class, 'updateContractStatus'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::get('download-terms-pdf', [ContractController::class, 'downloadTermsPdf']);
        Route::post('locations', [ContractController::class, 'findLocation']);
        Route::put('cancel-contract', [ContractController::class, 'cancelContract'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('withdraw-cancel-request', [ContractController::class, 'withdrawCancellationRequest'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('accept-cancel-request', [ContractController::class, 'acceptCancellationRequest'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::put('cancel-pending-contract', [ContractController::class, 'cancelPendingContract'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::post('get-contract-company-user-list', [ContractController::class, 'getContractCompanyUserList']);
        Route::delete('generated-contract', [ContractController::class, 'removeGeneratedContract'])
          ->middleware(['checkClientActive', 'RestrictContractIfAccountSuspended']);
        Route::get('contract-updates', [ContractController::class, 'contractStatusUpdates']);
      });

    /**---------------------------------------Cost Saving Dashboard------------------------------------------- */
    Route::prefix('cost-saving')->group(function() {
        Route::get('subscription-dropdown-items', [CostSavingController::class, 'getSubscriptionDropDownItems']);
        Route::post('overspend-analysis', [CostSavingController::class, 'getOverSpendAnalysis']);
        Route::post('cost-saving-monitoring-cards', [CostSavingController::class, 'getCostSavingMonitoringCards']);
    });

    /** --------------------------------------Messages APIs------------------------------ */
    Route::prefix('message')->group(function () {
        Route::post('compose-reply', [MessageController::class, 'composeReplyMessage'])->middleware('checkClientActive');
        Route::post('inbox', [MessageController::class, 'inboxMessageList']);
        Route::post('sent', [MessageController::class, 'sentMessageList']);
        Route::post('contracts', [MessageController::class, 'getContracts']);
        Route::post('assets', [MessageController::class, 'getAssets']);
        Route::post('recipients', [MessageController::class, 'getRecipients']);
        Route::post('remove', [MessageController::class, 'removeMessage'])->middleware('checkClientActive');
        Route::post('flag', [MessageController::class, 'flagMessage'])->middleware('checkClientActive');
        Route::get('details', [MessageController::class, 'messageDetails']);
        Route::post('update-status', [MessageController::class, 'updateMessageStatus'])->middleware('checkClientActive');
        Route::post('read-msg', [MessageController::class, 'readMessage']);
        Route::post('invite-partner-contact', [MessageController::class, 'sendInvitationEmail']);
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
      Route::get('suggested-matches-status', [OCSAgentController::class, 'suggestedMatchesMetaStatus']);
      Route::post('asset-matching', [OCSAgentController::class, 'createMatchedAssets']);
      Route::get('download/installer', [AADController::class, 'downloadInstaller']);
      Route::post('asset-listing', [AADController::class, 'getAssetListing']);
      Route::post('asset-details', [AADController::class, 'getAssetDetails']);
      Route::post('smart-created-listing', [AADController::class, 'getSmartCreatedAssets']);
      Route::post('cve-software-reporting', [AADController::class, 'getCVESoftwareData']);
      Route::post('cve-computer-reporting', [AADController::class, 'getCVEComputerData']);
      Route::post('unmatchable-assets', [AADController::class, 'getUnmatchableAssets']);
      Route::post('unmatchable-assets/drilldown', [AADController::class, 'getUnmatchableDrilldownAssets']);
      Route::get('filters', [AADController::class, 'getAidentifyFilters']);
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
      Route::get('subscription-product-info', [ConnectorReportController::class, 'getSubscriptionProductInfo']);
      Route::post('subscription-user-info', [ConnectorReportController::class, 'getSubscriptionUserInfo']);
      Route::post('asset-list', [ConnectorReportController::class, 'getAssetList']);
      Route::post('tanium-report', [ConnectorReportController::class, 'getTaniumReport']);
      Route::post('', [SubscriptionConnectorsController::class, 'createNewConnection']);
      Route::put('', [SubscriptionConnectorsController::class, 'updateNewConnection']);
      Route::get('connector-details', [SubscriptionConnectorsController::class, 'getConnectorDetails']);
      Route::get('connector-tab-counts', [ConnectorReportController::class, 'getConnectorTabCounts']);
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
      Route::post('dropdowns', [CCMController::class, 'dropDowns']);
      Route::get('scannedOn', [CCMController::class, 'scannedOn']);
      Route::post('monitoringCardsData', [CCMController::class, 'monitoringCardsData']);
      Route::post('ccmData', [CCMController::class, 'ccmData']);
      Route::get('ccmMetaData', [CCMController::class, 'ccmMetaData']);
      Route::get('ccmSubModuleTitle', [CCMController::class, 'ccmSubModuleTitle']);
      Route::get('platform', [CCMController::class, 'getPlatforms']);

    });

    /**---------------------------------------Technolgy Advanced View------------------------------------------- */
    Route::prefix('technology')->group(function() {
        Route::post('advanced-view', [AdvancedViewController::class, 'getAddedTechListing'])->middleware('checkClientActive');
        Route::post('export-advanced-view', [AdvancedViewController::class, 'exportTechnologyAdvancedView'])->middleware('checkClientActive');
        Route::get('dynamic-attributes', [AdvancedViewController::class, 'getClientDynamicAttributes']);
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

    Route::prefix('assets')->group(function () {
      Route::post('suggested-matches/listing', [SuggestedMatchController::class, 'getSuggestedMatchesListing']);
      Route::get('suggested-matches/status', [SuggestedMatchController::class, 'getSuggestedMatchesMetaStatus']);
      Route::get('suggested-matches/filter-options', [SuggestedMatchController::class, 'getFilterOptions']);
      /**---------------------------------------Bulk Assets upload via file------------------------------------------- */
      Route::prefix('bulk')->group(function () {
        Route::get('download-template', [BulkUploadController::class, 'downloadTemplate']);

        Route::prefix('upload')->group(function () {
          Route::post('initiate', [BulkUploadController::class, 'initiate']);
          Route::post('file', [BulkUploadController::class, 'simpleUpload']);
          Route::post('chunk', [BulkUploadController::class, 'uploadChunk']);
          Route::post('complete', [BulkUploadController::class, 'complete']);
          Route::post('cancel', [BulkUploadController::class, 'cancel']);
          Route::patch('{file_id}/discard', [BulkUploadController::class, 'discard']);

          Route::post('import-list', [BulkUploadController::class, 'getRecordsViaTechGroupImport'])->middleware('checkClientActive');
          Route::post('import-validation-summary', [BulkUploadController::class, 'getValidationSummary']);
          Route::post('validation-results', [BulkUploadController::class, 'getValidationResultsList']);

          Route::post('validate', [BulkUploadController::class, 'validateUpload']);
        });
      });
    });

    Route::prefix('stress-dashboard')->group(function() {
        Route::post('export-daily-detailed-stress-report', [StressDashboardController::class, 'exportDailyDetailedStressReport']);
    });
});

Route::get('v8/download-files', [TechnologyController::class, 'downloadFiles']);
// get asset QR.
Route::get('v8/asset-qrcodes', [TechnologyController::class, 'getAssetQr']);

/*--------------------------------- Asset discovery agent alert API ----------------------------------------*/
Route::prefix('v8')->namespace('api\v8')->group(function () {
  Route::prefix('aad')->group(function () {
    Route::get('tag-insertion', [OCSAgentController::class, 'insertTagValue']);
    Route::get('tag-validation', [OCSAgentController::class, 'validateTagValue']);
    Route::get('generate-alerts', [OCSAgentController::class, 'generateAlertAndUpdateTag']);
    Route::get('downloads', [OCSAgentController::class, 'aadDownloadFiles']);
  });
});

/** create subscription asset from SIP end */
Route::post('v8/connectors/subscription-asset', [SubscriptionConnectorsController::class, 'createSubscriptionAssets']);

/** asset-budget API to be used by Umer */
Route::get('v8/asset-budget', [TechnologyController::class, 'assetBudget']);

/** client user emials API to be used by Umer and SIP team*/
Route::get('v8/users', [SubscriptionConnectorsController::class, 'getUsers']);

// message version 2 initialization
// not used
Route::middleware('auth:api')->prefix('v2')->namespace('api\v2')->group(function () {
    Route::prefix('message')->group(function () {
        Route::post('message-inbox', [MessageController::class, 'mount']);
    });
});


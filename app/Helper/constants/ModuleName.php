<?php

/**
 * Constants Definition File
 *
 * This file contains various constants used throughout the application,
 * including socket event module names, payment and subscription related
 * constants, request-related constants, alert template IDs, user-related
 * constants, date formats, and more. These constants are utilized to
 * ensure consistency and avoid magic values in the code.
 */
// Socket event module names
const TEAM_MEMBER = 'aithentic_teammembers';
const LOCATION = 'aithentic_locations';
const TECHNOLOGY = 'aithentic_technologies';
const TECHNOLOGY_DETAILS = 'aithentic_technology_details';
const TECHNOLOGY_PARTNER = 'aithentic_technology_partners';
const TECHNOLOGY_LOCATION = 'aithentic_technology_locations';
const TECHNOLOGY_PARENT = 'aithentic_technology_parents';
const TECHNOLOGY_COMPONENT = 'aithentic_technology_components';
const PARTNER = 'aithentic_partner_details';
const PARTNER_LISTING = 'aithentic_partners';
const PARTNER_SHEETS = 'aithentic_InvestmentByPartners';
const TEAM_MEMBER_DETAILS_SOCKET = 'TeamMember';
const CONTRACT_ALERT = 'aithentic_contract_alerts';
const MESSAGE = 'aithentic_messages';
const MESSAGE_ALERT = 'aithentic_message_alert';
const SUBSCRIPTION_ALERT = 'aithentic_subscription_alert';
const TECHNOLOGY_LISTING = 'aithentic_technology_list';
const TECHNOLOGY_ALERT = 'aithentic_technology_alert';
const THREED_REQUIRED_ERROR = "authentication_required";
const PRODUCT_LISTING = 'product_listing';
const TEAM_MEMBER_INVITE = 'TeamMemberInvitation';
const ASSIGNED_USERS = 'aithentic_assigned_users';
const DEPARTMENT_LISTING = 'aithentic_department';
const AGING_ANALYTICS = 'aithentic_AgingAnalytics';
const SPEND_FORECAST = 'aithentic_SpendForecast';
const ZIP_IT_REPORTS = 'ItReports';
const ASSIGNED_USERS_EXPORT = 'aithentic_assigned_users_export';
const ASSET_HISTORY_EXPORT = 'aithentic_asset_history_export';
const ALERTS_EXPORT = 'aithentic_alerts_export';
const SUBSCRIPTION_CONNECTOR = "subscription_connector";
const ASSET_LOGS = "aithentic_assetActivity_export";
const TECHNOLOGY_TEMPLATE = 'TechnologyTemplate';
const TECHNOLOGY_ADVANCED_VIEW = 'technology_advanced_view';
const VULNERABILITIES_AND_EXPOSURES = 'vulnerabilitiesAndExposures';
const SOFTWARE_OBSOLESCENCE = 'softwareObsolescence';
const TECHNOLOGY_BULK_UPLOAD = 'technologyBulkUpload';
const SUBSCRIPTION_OVERVIEW = 'SubscriptionOverview';
const USER_OVERVIEW = 'UserOverview';
const EXPORT_MODULE = 'ExportModule';
const AIDENTIFY_SMART_CREATED_ASSETS = 'AidentifySmartCreatedAssets';
const AIDENTIFY_CVE_BY_SOFTWARE = 'AidentifyCVEBySoftware';
const AIDENTIFY_CVE_BY_COMPUTER = 'AidentifyCVEByComputer';

//Payments and subscription related
const PAYMENT_FAILED = 'paymentfailed';
const SETUP_FAILED = 'setupfailed';
const PAYMENT_SUCCESS = 'paymentsuccess';
const PAYMENT_CREDITED = 'paymentcredited';
const SUBSCRIPTION_FAILED = 'subscriptionfailed';
const THREED_SECURE_URL = '3d-secure-url';
const BANK = 'Bank';
const CARD = 'Card';
const BANK_ACCOUNT = 'bank_account';
const BANK_ACCOUNT_EXISTS = 'bank_account_exists';

// Request related
const CANCELLATION_REQUEST = 'CancellationRequest';
const SUSPEND_REQUEST = 'SuspendRequest';

// Alert template Ids
const CANCELLATION_REQUEST_ALERT_ID = '38';
const SUSPENDED_REQUESTED_ALERT_ID = '41';
const SUSPENDED_ALERT_ID = '42';
const UNSUSPEND_ALERT_ID = '43';
const CANCEL_SUSPEND_REQUESTED = '50';

//Message Related
const MESSAGE_UNREAD = '0';
const MESSAGE_READ = '1';

//User Related
const ADMIN_CLIENT_ID = '1';

//Date Formats
const DATE_FORMAT_DB = 'Y-m-d H:i:s';
const DATE_FORMAT_DATABASE = 'Y-m-d';
const DATE_FORMAT_UI_US = 'm/d/Y';

// Miscellaneous
const ADD = 'Add';
const ALERT = 'alert';
const ACTIVATE = 'Activate';
const SORT_HARDWARE = 'SortHardware';
const OTP_EXPIRED_TIME = '20';
const ALL_OF_THE_ABOVE = 'All of the above';
const BUSINESS_PROBLEMS = 'Wasting hours on asset control, Spreadsheets are delaying business decisions, Burning money-losing assets, Audit or compliance issues';
const EMAIL_PATTERN = '/^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/';

//Sorting
const ORDER_BY_ASC = 'asc';
const ORDER_BY_DESC = 'desc';

//ACL permissions names
const SYSTEM_ALERTS = 'System-Alerts';
const ASSETS_ALERTS = 'Assets-Alerts';
const CONTRACT_ALERTS = 'Contracts-Alerts';

// commercial plan type
const COMMERCIAL = 2;

// commercial email template type
const COMMERCIAL_UPDATE = 'commercialplan';

//OCS Related
const MATCHED_OCS_ASSETS = "Matched";
const UNMATCHED_OCS_ASSETS = "Unmatched";
const ALL_OCS_ASSETS = "All";

// AWS S3 Bucket
const S3_PUBLIC_BUCKET        = 's3';
const S3_PRIVATE_BUCKET       = 's3-private';
const S3_EXPORT_FILE_EXP_TIME = 60;
const IPSUBNET_S3_FILEPATH = 'Clients/IPSubnet/';

// OCS Agent
const LINUX_OS  = 'linux';
const WINDOWS_OS = 'windows';
const MAC_OS     = 'macos';
const LAP010 = "*LAP010*";

const OCS_AGENT_SOURCE_ID = 1;
const OCS_IP_SOURCE_ID = 2;
const OCS_SNMP_SOURCE_ID = 3;
const OCS_SOFTWARE_SOURCE_ID = 4;
const AITHENTIC_SOURCE_ID = 5;

const MA_STATUS = 'MatchedAssetsStatus';
const EXPORT_FILE_PATH = 'Exported-Files/';

const MICROSOFT_BRAND = 'Microsoft';
const PRODUCT_M365 = 'M365';
const PRODUCT_SNOW = 'ServiceNow';
const PRODUCT_SENTINELONE = 'SentinelOne';
const PRODUCT_JAMF = 'Jamf Pro';
const PRODUCT_INTUNE = 'Intune';
const PRODUCT_CROWDSTRIKE = 'CrowdStrike';
const PRODUCT_TANIUM = 'Tanium';
const PRODUCT_TENABLE = 'Tenable';

const DEFAULT_DATE_FORMAT = "Y-m-d";

const STRESS_DASHBOARD = 'stress_dashboard';

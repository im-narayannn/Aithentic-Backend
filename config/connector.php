<?php

/**
 * Connector Configurations
 *
 * This file contains configuration settings for various connectors.
 * Each connector includes its product ID, login URL, and brand ID.
 * The `brandId` field uniquely identifies each brand.
 * Additional fields can be added as needed.
 */

/**
 * Define constants for commonly used brand IDs
 */
if (!defined('M365_BRAND_ID')) {
    define('M365_BRAND_ID', 15);
}

return [
    /*
    |--------------------------------------------------------------------------
    | Microsoft 365 Connector
    |--------------------------------------------------------------------------
    */
    'm365' => [
        'productId' => 'M365',
        'loginUrl' => env('M365_LOGIN_URL'),
        'brandId' => M365_BRAND_ID,
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Workspace Connector
    |--------------------------------------------------------------------------
    */
    'gws' => [
        'productId' => 'GAPPS',
        'loginUrl' => env('GWS_LOGIN_URL'),
        'brandId' => 76,
    ],

    /*
    |--------------------------------------------------------------------------
    | Amazon Web Services Connector
    |--------------------------------------------------------------------------
    */
    'aws' => [
        'productId' => 'AWS',
        'loginUrl' => env('AWS_LOGIN_URL'),
        'brandId' => 1789,
    ],

    /*
    |--------------------------------------------------------------------------
    | ServiceNow Connector
    |--------------------------------------------------------------------------
    */
    'servicenow' => [
        'productId' => 'ServiceNow',
        'loginUrl' => env('SNOW_LOGIN_URL'),
        'brandId' => 1022,
    ],

    /*
    |--------------------------------------------------------------------------
    | SentinelOne Connector
    |--------------------------------------------------------------------------
    */
    'sentinelone' => [
        'productId' => 'SentinelOne',
        'loginUrl' => env('SENTINELONE_LOGIN_URL'),
        'brandId' => 912,
    ],

    /*
    |--------------------------------------------------------------------------
    | Jamf Pro Connector
    |--------------------------------------------------------------------------
    */
    'jamf' => [
        'productId' => 'Jamf Pro',
        'loginUrl' => env('JAMF_LOGIN_URL'),
        'brandId' => 326,
    ],

    /*
    |--------------------------------------------------------------------------
    | Microsoft Intune Connector
    | Uses the same brand ID as M365
    |--------------------------------------------------------------------------
    */
    'intune' => [
        'productId' => 'Intune',
        'loginUrl' => env('INTUNE_LOGIN_URL'),
        'brandId' => M365_BRAND_ID,
    ],

    /*
    |--------------------------------------------------------------------------
    | CrowdStrike Connector
    |--------------------------------------------------------------------------
    */
    'crowdstrike' => [
        'productId' => 'CrowdStrike',
        'loginUrl' => env('CROWD_STRIKE_URL'),
        'brandId' => 483,
    ],

    /*
    |--------------------------------------------------------------------------
    | Azure Cloud Utilization Connector
    | Uses the same brand ID as M365
    |--------------------------------------------------------------------------
    */
    'azurecloud' => [
        'productId' => 'Azure Cloud Utilization',
        'loginUrl' => env('AZURE_CLOUD_LOGIN_URL'),
        'brandId' => M365_BRAND_ID,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tanium Connector
    |--------------------------------------------------------------------------
    */
    'tanium' => [
        'productId' => 'Tanium',
        'loginUrl' => env('TANIUM_LOGIN_URL'),
        'brandId' => 982,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenable Connector
    |--------------------------------------------------------------------------
    */
    'tenable' => [
        'productId' => 'Tenable',
        'loginUrl' => env('TENABLE_LOGIN_URL'),
        'brandId' => 133,
    ],

    /*
    |--------------------------------------------------------------------------
    | Smartsheet Connector
    | The brand ID is configurable via environment variables
    | because Smartsheet does not have a fixed brand ID in every environment.
    |--------------------------------------------------------------------------
    */
    'smartsheet' => [
        'productId' => 'Smartsheet',
        'loginUrl' => env('SMARTSHEET_LOGIN_URL'),
        'brandId' => env('SMARTSHEET_BRAND_ID'),
    ],

     /*
    |--------------------------------------------------------------------------
    | Entra Id Connector
    |--------------------------------------------------------------------------
    */
    'entraid' => [
        'productId' => 'Microsoft Entra ID',
        'loginUrl' => env('ENTRA_ID_LOGIN_URL'),
        'brandId' => M365_BRAND_ID,
    ],

    /*
    |--------------------------------------------------------------------------
    | AAD Connector
    |--------------------------------------------------------------------------
    */
    'aad' => [
        'productId' => 'aiDentify',
        'loginUrl' => env('AAD_LOGIN_URL'),
        'brandId' => env('AAD_BRAND_ID'),
        'webhookUrl' => env('AIDENTIFY_WEBHOOK_URL')
    ],
];

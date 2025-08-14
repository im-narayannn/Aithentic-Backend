<?php

return [
    // custom utility constant for library
    'utility' => [
        /*
           |--------------------------------------------------------------------------
           | Application Name
           |--------------------------------------------------------------------------
           |
           | This value is the name of your application. This value is used when the
           | framework needs to place the application's name in a notification or
           | any other location as required by the application or its packages.
           |
       */
        'name' => env('REDIRECT_SHORT_URL', ''),

        /*
          |--------------------------------------------------------------------------
             Asset detail url constant for Technology Details
          |--------------------------------------------------------------------------
         */
        'asset_detail_url' => env('TECHNOLOGY_DETAIL_URL',''),

        /*
          |--------------------------------------------------------------------------
             different servers domain prefix
          |--------------------------------------------------------------------------
         */
        'domain_prefix' => env('FRONTEND_DOMAIN_PREFIX',''),

        /*
          |--------------------------------------------------------------------------
             Models Class declaration.
          |--------------------------------------------------------------------------
         */
        'model_class' => [
            //.... models will be here for generating and fetch QR.
            'ItemTech' => \App\Models\Technology\ItemTech::class,
        ],

         /*
          |--------------------------------------------------------------------------
             QR Storage Location for multiple entities
          |--------------------------------------------------------------------------
         */
        'storage' => [
            'technology' => env('FRONTEND_DOMAIN_PREFIX','')
                ? 'technology-'.env('FRONTEND_DOMAIN_PREFIX','')
                : 'technology-'.env('QR_STORAGE_LOCATION', ''),

            'partner' => env('FRONTEND_DOMAIN_PREFIX','')
                ? 'partner-'. env('FRONTEND_DOMAIN_PREFIX','')
                : 'partner-'. env('QR_STORAGE_LOCATION', ''),
        ],
    ],
];

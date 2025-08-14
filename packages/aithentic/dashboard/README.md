# Aithentic Dashboard
An Aithentic package module for the Laravel framework.

## Installation
Add these lines to your `composer.json` file

```json
{
    "autoload": {
        "psr-4": {
            "Aithentic\\Dashboard\\": "package/dashboard/src/"
        }
    }
}
```

And then in the terminal, run the following command.

`composer update` && `composer dump-autoload`

### Route cache to access endpoint
Routes Should always be cached before using endpoint.

```php
./artisan route:clear
./artisan clear-compiled
./artisan view:clear
./artisan config:clear
./artisan route:cache
```

### Publish the package config

Up next, you need to publish the package's config file that includes some defaults for us. To publish that, run the following command.

`php artisan vendor:publish --tag=dashboard-config`

You will now find the config file located in `/config/aithentic-dashboard-config.php`

### Get Route list

Access Routes using ```php Artisan Command```
```php 

./artisan route:list 

```
## End point access of Aithentic Dashboard

This module returns All chart data.

## 1. Get All Chart Response : charts

Request-Type: `GET`
```php
:api/v1/dashboard/charts?ClientRole=1 
--options : 1 == End User
--options: 2 == Subscriber

```

### Request Body
```
authorized Header : Bearer Token
```
### Response Body

```json
{
    "status": true,
    "execution_time": "0.44263386726379",
    "status_code": 200,
    "data": {
        "shared_tech": {},
        "tech_group": {},
        "tech_types": {},
        "tech_aging": {},
        "tech_auto_renew_forecast": [],
        "tech_forecast_spend": []
    },
    "message": "Chart fetched successfully"
}
```


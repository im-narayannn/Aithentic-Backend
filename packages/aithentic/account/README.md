# Aithentic Accounts
An Aithentic package module for the Laravel framework.

## Installation
Add these lines to your `composer.json` file

```json
{
    "autoload": {
        "psr-4": {
            "Aithentic\\Account\\": "package/account/src/"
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

`php artisan vendor:publish --tag=account-config`

You will now find the config file located in `/config/aithentic-account-config.php`

### Get Route list 

Access Routes using ```php Artisan Command```
```php 

./artisan route:list 

```
## End point access of Aithentic Account

## 1. Suspend Account route : account-suspend
   
Request-Type: `POST`
```php
:api/v1/account/account-suspend

```

### Request Body
```
authorized Header : Bearer Token
```
```json
{
    "description": "string",
    "endDate": "Date",
    "requestFor": "suspend",
    "startDate": "Date",
    "status": true
}
```
### Response Body

```json
{
    "status": true,
    "execution_time": "2.388041973114",
    "status_code": 200,
    "data": {
        "user": "object"
    },
    "message": "Account suspended successfully."
}

```

## 2. Restore Account route : account-restore

Request-Type: `PUT`

```php
:api/v1/account/account-restore
```

### Request Body
```
authorized Header : Bearer Token
```
```json
{
    "requestFor": "restore",
    "status": true
}
```
### Response Body

```json
{
    "status": true,
    "execution_time": "2.388041973114",
    "status_code": 200,
    "data": {
        "user": "object"
    },
    "message": "Account restored successfully."
}

```

## 3. Restore Account route : account-restore
 
Request-Type: `GET`

```php
:api/v1/account/previous-subscription
```

### Request Body
```
authorized Header : Bearer Token
```
### Response Body

```json
{
    "status": true,
    "execution_time": "0.07755708694458",
    "status_code": 200,
    "data": {
        "accountType": "Subscriber",
        "permission": "Read/Write",
        "agreementWith": "aithentic",
        "partnerType": null,
        "technology": 120,
        "billingType": "Yearly",
        "planStartDate": "2021-10-02 13:18:07",
        "nextBillingDate": "2022-10-02 13:18:07"
    },
    "message": "Previous subscription fetched successfully."
}

```


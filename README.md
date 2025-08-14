# Project Setup Guide

## Prerequisites

- **PHP 8.2**

  ```bash
  sudo apt install php8.2
  ```

- **Required PHP Extensions**

  ```bash
  sudo apt-get install curl php-cli php-mbstring php-curl git unzip
  sudo apt-get install php8.2 php8.2-mbstring php8.2-cli php8.2-imagick php8.2-fpm php8.2-common \
  php8.2-mysql php8.2-zip php8.2-gd php8.2-mbstring php8.2-curl php8.2-xml php8.2-bcmath php8.2-intl \
  php8.2-dom php8.2-xsl
  ```

- **Install Additional PHP Packages**
  ```bash
  sudo apt install php8.2-dev php-pear autoconf build-essential -y
  sudo pecl install opentelemetry
  ```
  After installing the extension, enable it in `php.ini`:
  ```bash
  sudo bash -c 'echo "extension=opentelemetry.so" >> /etc/php/8.2/cli/php.ini'
  ```
  Verify installation:
  ```bash
  php -m | grep opentelemetry
  ```
  This should return `opentelemetry` as one of the installed PHP modules.

## Install Composer

```bash
sudo apt install composer
```

## Clone the Repository

```bash
git clone <repository-url> /var/www/html/project-directory
```

## Environment Configuration

- Create `.env` and `.env.local` files. If your system cannot communicate with the secret manager, consult the Dev Team.

## Install Dependencies

Navigate to the root of the project directory and run:

```bash
composer install
```

## Create Required Directories

```bash
mkdir -p bootstrap/cache storage/app storage/framework
```

## Autoload Classes

```bash
composer dump-autoload
```

Ensure this runs without errors.

## Database Connection

To connect to the development or QA databases, enable SSH tunneling using the local system terminal. These RDS databases are behind a bastion server.

## Install and Run Redis

Follow the guide here: [How to Install and Secure Redis](https://www.digitalocean.com/community/tutorials/how-to-install-and-secure-redis-on-ubuntu-20-04)

## Start Laravel Application

```bash
php artisan serve
```
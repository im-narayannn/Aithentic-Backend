#!/bin/bash
set -e

# Remove .env file before running the application (if needed)
rm -f /var/www/aithentic-web/.env

# Ensure correct permissions
chown -R www-data:www-data /var/www/aithentic-web
chmod -R 775 /var/www/aithentic-web/storage /var/www/aithentic-web/bootstrap/cache

# Allow Composer plugins to run as root
#export COMPOSER_ALLOW_SUPERUSER=1

# Start php-fpm, Its required to add before optimize command to load system varialbles instead of .env
service php8.2-fpm start

# Optimize Laravel application
php artisan optimize

# Composer dump autoload
composer dump-autoload

# Optimize Laravel application
php artisan optimize

# Terminate Horizon
php artisan horizon:terminate

# Clear all caches
#php artisan cache:clear
#php artisan config:clear
#php artisan route:clear
#php artisan view:clear

# Purge Horizon
#php artisan horizon:purge

# Restart the queue
#php artisan queue:restart

# Start Supervisor
#/usr/bin/supervisord -c /etc/supervisor/supervisord.conf

# Source of envvars
source /etc/apache2/envvars

# Start Apache in the foreground
/usr/sbin/apache2ctl -D FOREGROUND

# Start Apache in the foreground
##service apache2 restart
#apache2-foreground
#echo "Running artisan optimize command"
# php artisan optimize

###/usr/sbin/apache2ctl -D FOREGROUND
##service apache2 start
##tail -f /var/log/apache2/*

# Continue with the default entrypoint (e.g., apache2-foreground)
#exec "$@"
# Start Apache with 'apache2-foreground'
#apache2-foreground

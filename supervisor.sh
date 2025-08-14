#!/bin/bash
set -e

# Remove .env file before running the application (if needed)
rm -f /var/www/aithentic-web/.env

# Ensure correct permissions
chown -R www-data:www-data /var/www/aithentic-web
chmod -R 775 /var/www/aithentic-web/storage /var/www/aithentic-web/bootstrap/cache

# Clear all caches
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear

php artisan config:cache
php artisan route:cache
php artisan view:cache

# Start php-fpm
#service php8.2-fpm start

# Optimize Laravel application
php artisan optimize

# Composer dump autoload
composer dump-autoload

# Terminate Horizon
php artisan horizon:terminate

# Purge Horizon
php artisan horizon:purge

# Restart the queue
#php artisan queue:stop
php artisan queue:restart

# Start Supervisor
/usr/bin/supervisord -c /etc/supervisor/supervisord.conf

# Source of envvars
source /etc/apache2/envvars

# Start Apache in the foreground
/usr/sbin/apache2ctl -D FOREGROUND

# Start Apache in the foreground
service apache2 restart
#apache2-foreground

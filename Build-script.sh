#!/bin/bash
set -e

# Start Supervisor
/usr/bin/supervisord  -c /etc/supervisor/supervisord.conf

# source of envvars
source /etc/apache2/envvars

/usr/sbin/apache2ctl -D FOREGROUND

# Start Supervisor
#/usr/bin/supervisord -c /etc/supervisor/supervisord.conf 
#service supervisor start

# Optimize Laravel application
php artisan optimize

# Terminate Horizon
php artisan horizon:terminate

# Purge Horizon
php artisan horizon:purge

# Restart the queue
php artisan queue:restart


# Start Apache in the foreground
service apache2 restart
#apache2-foreground
 


# Continue with the default entrypoint (e.g., apache2-foreground)
#exec "$@"
# Start Apache with 'apache2-foreground'
#apache2-foreground
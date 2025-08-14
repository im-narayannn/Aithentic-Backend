# Base image from ECR
FROM 323500295462.dkr.ecr.us-east-2.amazonaws.com/base-image:web-22.04

# PHP Optimizations
RUN sed -i 's/memory_limit = .*/memory_limit = 2048M/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/max_execution_time = .*/max_execution_time = 2400/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/upload_max_filesize = .*/upload_max_filesize = 640M/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/post_max_size = .*/post_max_size = 640M/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;opcache.enable=.*/opcache.enable=1/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;opcache.memory_consumption=.*/opcache.memory_consumption=256/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;opcache.max_accelerated_files=.*/opcache.max_accelerated_files=20000/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;opcache.validate_timestamps=.*/opcache.validate_timestamps=0/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;opcache.save_comments=.*/opcache.save_comments=1/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;realpath_cache_size =.*/realpath_cache_size = 4096K/' /etc/php/8.2/fpm/php.ini \
    && sed -i 's/;realpath_cache_ttl =.*/realpath_cache_ttl = 600/' /etc/php/8.2/fpm/php.ini

# Add Supervisor configuration
#COPY laraval-app.conf /etc/supervisor/conf.d/laraval-app.conf

# Add Apache2 configuration
COPY apache2/envvars /etc/apache2/envvars
COPY apache2/apache2.conf /etc/apache2/apache2.conf
COPY apache2/ports.conf /etc/apache2/ports.conf
COPY apache2/sites-available/aithentic-web.conf /etc/apache2/sites-available/aithentic-web.conf
COPY apache2/sites-available/aithentic-web-le-ssl.conf /etc/apache2/sites-available/aithentic-web-le-ssl.conf

# PHP-FPM Optimization
COPY apache2/php-fpm-www-pool /etc/php/8.2/fpm/pool.d/www.conf

# Enable necessary Apache modules
RUN a2dissite 000-default.conf default-ssl.conf \
    && a2dismod mpm_prefork \
    && a2enmod mpm_event \
    && a2enmod rewrite ssl headers http2 proxy_fcgi fcgid proxy deflate \
    && a2enconf php8.2-fpm \
    && a2ensite aithentic-web-le-ssl.conf

# Set working directory
WORKDIR /var/www/aithentic-web

# Create directories and set permissions
RUN mkdir -p bootstrap/cache storage/logs storage/app/Temp_ExportFiles public/IT-Reports public/Aithentic-Agent storage/app/public/Invoices storage/app/public/Aithentic-Agent storage/framework/views storage/framework/cache storage/framework/sessions storage/app/public/ContractDocs/Pdf storage/app/public/ContractDocs/Html storage/app/public/ContractDocs/Docs storage/app/public/ContractDocs data \
    && chmod -R 775 bootstrap/cache storage/logs storage/app/Temp_ExportFiles public/IT-Reports public/Aithentic-Agent storage/app/public/Invoices storage/app/public/Aithentic-Agent storage/framework/views storage/framework/cache storage/framework/sessions storage/app/public/ContractDocs/Pdf storage/app/public/ContractDocs/Html storage/app/public/ContractDocs/Docs storage/app/public/ContractDocs data \
    && touch storage/logs/cron-output \
             storage/logs/database.log \
             storage/logs/laravel.log \
             storage/logs/queue.log \
             storage/logs/stripe.log \
    && chmod -R 775 storage \
    && chown -R www-data:www-data storage

# Copy application files
COPY testing.docx /var/www/aithentic-web/storage/app/public/ContractDocs
COPY testing.pdf /var/www/aithentic-web/storage/app/public/ContractDocs/Pdf
COPY . /var/www/aithentic-web

# Install Composer and dependencies
RUN curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php \
    && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer \
    && composer install \
    && chown -R www-data:www-data /var/www/aithentic-web/storage /var/www/aithentic-web/bootstrap/cache /var/www/aithentic-web

# Configure Apache status
RUN sed -i '/Require ip 192.0.2.0/i\       Require all granted' /etc/apache2/mods-enabled/status.conf \
    && sed -i '/index.php/i\   RewriteCond %{REQUEST_URI} !=/server-status' /var/www/aithentic-web/public/.htaccess

# Expose port
EXPOSE 80

# Copy entrypoint scripts and set permissions
COPY execution.sh /var/www/aithentic-web/
RUN chmod +x /var/www/aithentic-web/execution.sh

# Set entrypoint command
ENTRYPOINT ["/var/www/aithentic-web/execution.sh"]

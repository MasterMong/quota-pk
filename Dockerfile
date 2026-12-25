# The server mounts the .env file at /var/www/html/.env when the container starts.
FROM composer:2 AS app
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader \
    && rm -rf docker \
    && chmod -R u=rwX,go=rX .

FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/quota.ini $PHP_INI_DIR/conf.d/zz-quota.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-quota.conf
COPY --from=app /app /var/www/html
# The base image leaves this folder writable by everyone.
RUN chown root:root /var/www/html && chmod 755 /var/www/html
EXPOSE 80
# A static file, so a short database fault does not restart the site.
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS -o /dev/null http://127.0.0.1/favicon/favicon.ico || exit 1

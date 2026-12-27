FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --prefer-dist --no-dev --no-scripts --no-plugins --no-interaction --no-progress

FROM php:8.4-cli-alpine
RUN docker-php-ext-install pdo_mysql pcntl
WORKDIR /app
COPY --from=dependencies /app/ ./
COPY *.php *.html ./
RUN mkdir -p bootstrap/cache storage/logs storage/framework/views storage/framework/cache storage/framework/sessions public config resources/views app && chown -R www-data storage bootstrap
USER www-data
CMD ["php","-S","0.0.0.0:8080","index.php"]

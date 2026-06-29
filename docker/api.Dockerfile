FROM php:8.4-cli-alpine

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

RUN apk add --no-cache postgresql-dev postgresql-client libzip-dev oniguruma-dev bash git unzip

RUN docker-php-ext-install pdo_pgsql mbstring zip bcmath pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY apps/api/composer.json apps/api/composer.lock /app/

RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY apps/api /app

RUN composer dump-autoload --optimize

COPY docker/api-entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

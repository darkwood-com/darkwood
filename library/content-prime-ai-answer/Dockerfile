FROM composer:2 AS composer

FROM php:8.5-cli-trixie

WORKDIR /app

RUN apt-get update \
    && apt-get install -y --no-install-recommends chromium chromium-driver libzip-dev unzip \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --optimize-autoloader
COPY LinkedInScraper.php scraper-login.php ./
COPY public/ public/

ENV CHROMIUM_BINARY=/usr/bin/chromium CHROMIUM_NO_SANDBOX=1 HOME=/tmp
USER www-data

EXPOSE 3000

CMD ["php", "-S", "0.0.0.0:3000", "-t", "public", "public/index.php"]

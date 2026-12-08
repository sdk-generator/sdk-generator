ARG PHP_IMAGE=php:8.4.28-cli-trixie@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01
ARG COMPOSER_IMAGE=composer:2.11.2@sha256:cd3a90dc5624c59a2f9ddf80dad08569f06416db31de519024f249d63bca554b
FROM ${COMPOSER_IMAGE} AS composer
FROM ${PHP_IMAGE}
RUN apt-get update -qq && apt-get install -y -qq git unzip libicu-dev libzip-dev >/dev/null \
    && docker-php-ext-install -j2 intl zip >/dev/null
COPY --from=composer /usr/bin/composer /usr/bin/composer
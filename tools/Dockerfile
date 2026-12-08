FROM php:8.3-cli-alpine
RUN apk add --no-cache bash curl git unzip zip mariadb-client python3 oniguruma-dev libzip-dev $PHPIZE_DEPS && docker-php-ext-install mysqli mbstring zip && apk del $PHPIZE_DEPS
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app

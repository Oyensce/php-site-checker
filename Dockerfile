FROM php:8.4-cli-alpine

RUN apk add --no-cache curl-dev \
    && docker-php-ext-install curl \
    && apk del curl-dev

WORKDIR /app
COPY composer.json composer.lock ./
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN composer install --no-dev --no-interaction --prefer-dist
COPY bin ./bin
COPY src ./src
COPY examples ./examples

ENTRYPOINT ["php", "bin/site-checker"]
CMD ["--help"]

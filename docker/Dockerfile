FROM composer:2 AS composer
FROM node:24-bookworm-slim AS node
FROM php:8.4-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev libzip-dev libonig-dev libsqlite3-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j2 gd mbstring pdo_mysql pdo_sqlite zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY docker/entrypoint.sh /usr/local/bin/baham-dev
COPY docker/development.ini /usr/local/etc/php/conf.d/baham-development.ini
RUN chmod 755 /usr/local/bin/baham-dev
WORKDIR /app
ENTRYPOINT ["/usr/local/bin/baham-dev"]
CMD ["serve"]

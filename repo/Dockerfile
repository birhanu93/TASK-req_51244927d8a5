# Single image that runs the Laravel (PHP 8.4) stack AND the Node 20 tooling
# used by Vite + Vitest. Having both runtimes in one image means `run_tests.sh`
# can execute the backend PHPUnit suite and the frontend Vitest suite inside
# the same container — no host-side PHP/Node/Composer is required.

FROM php:8.4-cli-bookworm

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    NODE_VERSION=20

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        git curl ca-certificates unzip libzip-dev libonig-dev libicu-dev \
        libxml2-dev zlib1g-dev libsqlite3-dev libpq-dev \
        libpng-dev libjpeg-dev libfreetype6-dev \
 && curl -fsSL https://deb.nodesource.com/setup_${NODE_VERSION}.x | bash - \
 && apt-get install -y --no-install-recommends nodejs \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install pdo pdo_sqlite pdo_pgsql mbstring intl bcmath zip gd \
 && curl -sS https://getcomposer.org/installer | php -- \
        --install-dir=/usr/local/bin --filename=composer \
 && apt-get clean \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist

COPY package.json ./
RUN npm install --no-audit --no-fund

COPY . .
RUN composer dump-autoload --optimize \
 && cp -n .env.example .env || true \
 && php artisan key:generate --force \
 && mkdir -p storage/framework/{cache,sessions,views} database \
 && touch database/database.sqlite \
 && npm run build

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]


# ==================================================
# ETAPA 1: Compilacion de recursos frontend
# ==================================================

FROM node:24-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci --no-audit --no-fund

COPY . .

RUN npm run build


# ==================================================
# ETAPA 2: Aplicacion Laravel
# ==================================================

FROM sigac-php:local AS application

WORKDIR /var/www/html

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts \
    --no-autoloader

COPY . .

COPY --from=frontend /app/public/build ./public/build

RUN mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

RUN composer dump-autoload \
    --no-dev \
    --optimize \
    --strict-psr \
    --no-scripts

RUN --network=none php artisan package:discover --ansi

RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]


# ==================================================
# ETAPA 3: Servidor web Nginx
# ==================================================

FROM nginx:stable-alpine AS web

WORKDIR /var/www/html

COPY --from=application /var/www/html/public ./public

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

EXPOSE 80

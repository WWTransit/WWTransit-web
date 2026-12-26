FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN --mount=type=secret,id=ca,target=/etc/ssl/certs/ca-certificates.crt \
    composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY app app
COPY database database
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM node:26-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN --mount=type=secret,id=ca,target=/etc/ssl/certs/ca-certificates.crt \
    NODE_EXTRA_CA_CERTS=/etc/ssl/certs/ca-certificates.crt npm ci --no-audit --no-fund
COPY resources resources
COPY vite.config.js ./
RUN npm run build && npm prune --omit=dev --offline --no-audit

FROM php:8.5-apache
RUN docker-php-ext-install -j2 pdo_mysql \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && a2enmod rewrite \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf
COPY --from=assets /usr/local/bin/node /usr/local/bin/node
COPY --from=assets /app/node_modules node_modules
COPY --from=dependencies /app/vendor vendor
COPY . .
COPY --from=assets /app/public/build public/build
RUN chmod -R a+rX app bootstrap config database public resources routes artisan composer.json package.json && mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
RUN php artisan package:discover && node --version
CMD ["sh", "-ec", "php artisan migrate --force --no-interaction && exec apache2-foreground"]

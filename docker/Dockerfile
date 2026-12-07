# Production image ghcr.io/powie/confsafe: web (default), queue worker or scheduler.
#
#   docker build -f docker/Dockerfile --build-arg CONFSAFE_VERSION=1.0.0 -t ghcr.io/powie/confsafe:1.0.0 .
#
# Configuration comes from environment variables only (no .env file in the image).

FROM php:8.4-cli-trixie AS vendor

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev \
    && docker-php-ext-install intl zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

COPY app/composer.json app/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY app/ ./
RUN rm -rf bootstrap/cache/*.php tests \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan filament:assets --no-interaction


FROM golang:1.27-alpine AS cli

ARG CONFSAFE_VERSION=dev

WORKDIR /src
COPY cli/ ./
RUN sh build.sh "$CONFSAFE_VERSION" && cp install.sh dist/


FROM php:8.4-apache-trixie

ARG CONFSAFE_VERSION=dev

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev \
    && docker-php-ext-install intl pdo_mysql zip opcache \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php-production.ini "$PHP_INI_DIR/conf.d/zz-confsafe.ini"
COPY docker/apache-confsafe.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.prod.sh /usr/local/bin/confsafe-entrypoint
COPY docker/healthcheck.sh /usr/local/bin/confsafe-healthcheck

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html

# The CLI for all platforms, matching this server version, served under /cli/.
COPY --from=cli /src/dist /var/www/html/public/cli

RUN chmod +x /usr/local/bin/confsafe-entrypoint /usr/local/bin/confsafe-healthcheck \
    && sed -i 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    DB_CONNECTION=mysql \
    CONFSAFE_VERSION=${CONFSAFE_VERSION}

LABEL org.opencontainers.image.title="confsafe" \
      org.opencontainers.image.version="${CONFSAFE_VERSION}" \
      org.opencontainers.image.source="https://github.com/powie/confsafe" \
      org.opencontainers.image.licenses="AGPL-3.0-or-later"

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD ["confsafe-healthcheck"]

ENTRYPOINT ["confsafe-entrypoint"]
CMD ["web"]

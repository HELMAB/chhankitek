# Chhankitek docs + public API (deployed on Render).
# Build from the repository root (it needs src/ and composer.*):
#   docker build -f docs/Dockerfile -t chhankitek-playground .
# Netlify still serves docs/ as a static site; this image serves the same
# files plus /api/* backed by the package source in src/.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
COPY src ./src
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --ignore-platform-reqs

# FrankenPHP: production PHP app server (Caddy), replacing `php -S`.
FROM dunglas/frankenphp:1-php8.3-alpine
WORKDIR /app

ENV CHHANKITEK_CACHE_DIR=/app/cache \
    PORT=10000 \
    SERVER_NAME=:10000 \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY docs ./docs
COPY docs/Caddyfile /etc/frankenphp/Caddyfile

# Pre-compute the slow per-year values so first requests are fast.
ARG WARM_FROM=2018
ARG WARM_TO=2032
RUN php docs/server/warm-cache.php "$WARM_FROM" "$WARM_TO" \
    && adduser -D -H app \
    && chown -R app:app /app/cache

USER app
EXPOSE 10000

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

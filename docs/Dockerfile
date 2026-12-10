# Chhankitek docs + public API (deployed on Render).
# Build from the repository root (it needs src/ and composer.*):
#   docker build -f docs/Dockerfile -t chhankitek-playground .
# Netlify still serves docs/ as a static site; this image serves the same
# files plus /api/* backed by the package source in src/.

FROM composer:2 AS vendor
WORKDIR /app
# composer.lock is git-ignored (this is a library), so resolve dependencies
# here, pinned to the PHP version of the runtime image below.
COPY composer.json ./
COPY src ./src
RUN composer config platform.php 8.3.0 \
    && composer update --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

# FrankenPHP: production PHP app server (Caddy), replacing `php -S`.
FROM dunglas/frankenphp:1-php8.3-alpine
WORKDIR /app

ENV CHHANKITEK_CACHE_DIR=/app/cache \
    PORT=10000 \
    SERVER_NAME=:10000 \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

# The binary ships with cap_net_bind_service (for ports < 1024). Platforms that
# drop capabilities, like Render, then refuse to exec it ("Operation not
# permitted"). We listen on 10000, so remove the capability.
# max_execution_time: a year that was not pre-computed can take tens of
# seconds on Render's free 0.1 CPU; stay below Cloudflare's 100 s cut-off.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'max_execution_time = 60\n' > "$PHP_INI_DIR/conf.d/zz-chhankitek.ini" \
    && setcap -r /usr/local/bin/frankenphp

COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY docs ./docs
COPY docs/Caddyfile /etc/frankenphp/Caddyfile

# Pre-compute so first requests are fast: per-year values for WARM_FROM..TO,
# and every single day (with observances) for WARM_DAYS_FROM..TO.
ARG WARM_FROM=2000
ARG WARM_TO=2050
ARG WARM_DAYS_FROM=2018
ARG WARM_DAYS_TO=2032
RUN php docs/server/warm-cache.php "$WARM_FROM" "$WARM_TO" "$WARM_DAYS_FROM" "$WARM_DAYS_TO" \
    && adduser -D -H app \
    && chown -R app:app /app/cache

USER app
EXPOSE 10000

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

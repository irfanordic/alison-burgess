# The backend as a container image: what Render (or any host) runs.
#
# serversideup/php is a PHP image made for Laravel: nginx + PHP-FPM, sensible
# production settings, and "autorun" scripts that cache the config and run the
# database migrations every time the container starts.
FROM docker.io/serversideup/php:8.5-fpm-nginx

ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_STORAGE_LINK=false \
    SSL_MODE=off

# Extras on top of the image's defaults (which already include pdo_pgsql):
# gd lets the invoice PDFs (dompdf) include images.
USER root
RUN install-php-extensions gd
USER www-data

WORKDIR /var/www/html

# Dependencies first, in their own layer: rebuilt only when composer.lock changes,
# so a code-only change deploys much faster.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi

# Runs after the image's own start-up scripts (migrations are number 50).
COPY --chown=www-data:www-data --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

# nginx listens here; Render sends traffic to it.
EXPOSE 8080

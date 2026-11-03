#!/bin/sh
# Staging only (SEED_DEMO_DATA=true): fill a brand-new database with the fictional demo firm.
# Never set this where real client data lives.
set -e

if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    php /var/www/html/artisan demo:seed-if-empty
fi

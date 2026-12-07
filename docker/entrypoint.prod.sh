#!/bin/sh
# Entrypoint of the production image. Roles: web (default), queue, scheduler,
# or any other command (e.g. "php artisan confsafe:create-super-admin").
set -eu

cd /var/www/html

require() {
    eval "value=\${$1:-}"
    if [ -z "$value" ]; then
        echo "confsafe: environment variable $1 is required" >&2
        exit 1
    fi
}

role="${1:-web}"
echo "$role" > /tmp/confsafe-role

case "$role" in
    web|queue|scheduler)
        require APP_KEY
        require APP_URL
        require CONFSAFE_MASTER_KEY
        require DB_HOST
        require DB_DATABASE
        require DB_USERNAME
        require DB_PASSWORD

        # Caches are built at start because they depend on the runtime environment.
        php artisan optimize --no-interaction >/dev/null

        if [ "$role" = "web" ] && [ "${CONFSAFE_AUTO_MIGRATE:-false}" = "true" ]; then
            # --isolated keeps parallel web replicas from migrating at the same time.
            # The lock lives in the cache store, whose table only exists after the
            # first migration, so a fresh install migrates without it.
            if php artisan db:table cache_locks --no-interaction >/dev/null 2>&1; then
                php artisan migrate --force --isolated --no-interaction
            else
                php artisan migrate --force --no-interaction
            fi
        fi
        ;;
esac

case "$role" in
    web)
        exec apache2-foreground
        ;;
    queue)
        exec php artisan queue:work --tries=3 --timeout=90 --sleep=3
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac

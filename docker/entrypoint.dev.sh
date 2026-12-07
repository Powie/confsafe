#!/bin/sh
set -eu

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -Eq '^APP_KEY=base64:.+' .env; then
    php artisan key:generate --no-interaction
fi

if ! grep -Eq '^CONFSAFE_MASTER_KEY=base64:.+' .env; then
    # Development only: production keys are generated and stored by the operator.
    sed -i '/^CONFSAFE_MASTER_KEY=/d' .env
    [ -n "$(tail -c1 .env)" ] && echo >> .env
    php artisan confsafe:generate-master-key --no-interaction | grep '^CONFSAFE_MASTER_KEY=' >> .env
fi

php artisan filament:assets --no-interaction --silent

exec "$@"

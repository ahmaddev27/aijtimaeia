#!/bin/sh
# Container entrypoint. Usage: <image> [php-fpm | horizon | scheduler | pulse | pulse-check | <any command>]
# Caches are built here, at start, never at image build: they depend on the runtime .env.
set -eu

cd /var/www/html

optimize() {
    if [ "${SKIP_OPTIMIZE:-false}" = "true" ]; then
        return 0
    fi
    php artisan optimize
}

command="${1:-php-fpm}"

case "$command" in
    php-fpm)
        optimize
        exec php-fpm
        ;;
    horizon)
        optimize
        exec php artisan horizon
        ;;
    scheduler)
        optimize
        exec php artisan schedule:work
        ;;
    pulse)
        optimize
        exec php artisan pulse:work
        ;;
    pulse-check)
        optimize
        # On a fresh install the stack starts before the migration (a separate, deliberate step). Its first
        # samples would crash `pulse:work` on the missing tables, so wait until they exist.
        until php artisan db:table pulse_entries > /dev/null 2>&1; do
            sleep 15
        done
        exec php artisan pulse:check
        ;;
    *)
        exec "$@"
        ;;
esac

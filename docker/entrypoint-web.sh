#!/bin/sh
set -eu

mkdir -p runtime storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache
if [ ! -e .env ]; then ln -s runtime/.env .env; fi
if [ ! -s runtime/.env ]; then cp .env.example runtime/.env; fi
if ! grep -q '^APP_KEY=base64:' runtime/.env; then php artisan key:generate --force; fi
touch database/database.sqlite
chown -R app:app runtime database storage bootstrap/cache
su -s /bin/sh app -c 'php artisan package:discover --ansi && php artisan migrate --force && php artisan queue:work database --sleep=1 --tries=1 --timeout=900' &
exec su -s /bin/sh app -c 'php artisan serve --host=0.0.0.0 --port=8000'

#!/bin/sh
set -eu

mkdir -p runtime storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache
if [ ! -e .env ]; then ln -s runtime/.env .env; fi
if [ ! -s runtime/.env ]; then cp .env.example runtime/.env; fi
if ! grep -q '^APP_KEY=base64:' runtime/.env; then php artisan key:generate --force; fi
touch database/database.sqlite
chown -R app:app runtime database storage bootstrap/cache
# Clear caches from an older image before loading the current routes/config.
# Bootstrap must finish before either HTTP or queue starts. With `set -e`, a
# package/migration error exits the container instead of serving a false-ready
# application.
su -s /bin/sh app -c 'php artisan optimize:clear && php artisan package:discover --ansi && php artisan migrate --force'

queue_pid=''
web_pid=''
cleanup() {
    [ -z "$queue_pid" ] || kill "$queue_pid" 2>/dev/null || true
    [ -z "$web_pid" ] || kill "$web_pid" 2>/dev/null || true
}
trap cleanup INT TERM EXIT

su -s /bin/sh app -c 'exec php artisan queue:work redis --queue=default,highlights --sleep=1 --tries=1 --timeout=21600' &
queue_pid=$!
su -s /bin/sh app -c 'exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload' &
web_pid=$!

# If queue exits, stop HTTP and make the container fail instead of showing a
# misleading forever-processing state.
while kill -0 "$queue_pid" 2>/dev/null; do
    if ! kill -0 "$web_pid" 2>/dev/null; then
        exit 1
    fi
    sleep 1
done
echo 'Queue worker đã dừng bất thường; web sẽ dừng theo.' >&2
kill "$web_pid" 2>/dev/null || true
wait "$web_pid" 2>/dev/null || true
exit 1

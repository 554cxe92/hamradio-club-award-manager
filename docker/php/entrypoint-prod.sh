#!/bin/bash
set -e

WORKDIR="/var/www/html"

# Wait for MySQL to be ready
echo "==> Waiting for MySQL..."
until php -r "
    \$dsn = 'mysql:host=${DB_HOST:-db};port=${DB_PORT:-3306};dbname=${DB_DATABASE:-hb9vc_logbook}';
    try {
        new PDO(\$dsn, '${DB_USERNAME:-laravel}', '${DB_PASSWORD:-secret}');
        echo 'ok';
    } catch (Exception \$e) {
        exit(1);
    }
" 2>/dev/null; do
    echo "   MySQL not ready yet, retrying in 2s..."
    sleep 2
done
echo "==> MySQL is ready."

# Run migrations
echo "==> Running database migrations..."
php artisan migrate --force

# Optimize (cache config, routes, views)
echo "==> Optimizing application..."
php artisan optimize

# Ensure storage directories exist and are writable
echo "==> Fixing storage permissions..."
mkdir -p "${WORKDIR}/storage/app/uploads/templates" \
         "${WORKDIR}/storage/app/uploads/diplomas" \
         "${WORKDIR}/storage/logs" \
         "${WORKDIR}/storage/framework/sessions" \
         "${WORKDIR}/storage/framework/views" \
         "${WORKDIR}/storage/framework/cache/data" \
         "${WORKDIR}/bootstrap/cache"
chown -R www-data:www-data "${WORKDIR}/storage" "${WORKDIR}/bootstrap/cache"
chmod -R 775 "${WORKDIR}/storage" "${WORKDIR}/bootstrap/cache"

# Copy public assets to shared volume for nginx
if [ -d "/shared-public" ]; then
    echo "==> Syncing public/ to shared nginx volume..."
    cp -a "${WORKDIR}/public/." /shared-public/
fi

echo "==> Production setup complete. Starting PHP-FPM..."
exec "$@"

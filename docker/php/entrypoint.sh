#!/bin/bash
set -e

WORKDIR="/var/www/html"

echo "==> Checking Laravel installation..."

# First-time setup: create Laravel project if not yet present
if [ ! -f "${WORKDIR}/composer.json" ]; then
    echo "==> No composer.json found — installing fresh Laravel 11..."
    composer create-project laravel/laravel:^11.0 /tmp/laravel --no-interaction --prefer-dist
    cp -a /tmp/laravel/. "${WORKDIR}/"
    rm -rf /tmp/laravel
    echo "==> Laravel scaffold created."
fi

# Install/update Composer dependencies if vendor/ is missing
if [ ! -d "${WORKDIR}/vendor" ]; then
    echo "==> Installing Composer dependencies..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

# Copy .env if missing
if [ ! -f "${WORKDIR}/.env" ]; then
    echo "==> Copying .env.example → .env..."
    cp "${WORKDIR}/.env.example" "${WORKDIR}/.env"
fi

# Generate app key if not set (skip if already provided via environment)
if [ -z "${APP_KEY:-}" ] && ! grep -q "^APP_KEY=base64:" "${WORKDIR}/.env" 2>/dev/null; then
    echo "==> Generating application key..."
    php artisan key:generate --force
fi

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

# Install npm dependencies and build assets if package.json exists and node_modules is missing
if [ -f "${WORKDIR}/package.json" ] && [ ! -d "${WORKDIR}/node_modules" ]; then
    echo "==> Installing npm dependencies..."
    npm install
fi

# Build assets in dev mode (vite dev is handled by a separate process or npm run dev)
# In this dev setup we use --watch in background, but skip here for simplicity
# The user can run: make npm-dev

# Ensure storage directories exist and are writable by www-data
# (The 'uploads' Docker named volume is root-owned on first creation)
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

echo "==> Setup complete. Starting PHP-FPM..."
exec "$@"

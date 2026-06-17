#!/bin/sh
set -e

cd /var/www/html

export PORT="${PORT:-80}"

echo "==> Rendering Nginx config for port ${PORT}..."
envsubst '${PORT}' < /var/www/html/docker/nginx/default.conf > /etc/nginx/http.d/default.conf

echo "==> Linking storage..."
php artisan storage:link --force 2>/dev/null || true

echo "==> Caching config, routes, views..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Run pending migrations on every container start. Idempotent: Laravel only
# applies migrations not yet recorded in the `migrations` table. NEVER use
# `migrate:fresh` here — it drops every public table and wipes production
# data. The Dokploy dashboard pre-deploy command must also be left empty (or
# set to `php artisan migrate --force`) for the same reason.
echo "==> Running pending database migrations..."
php artisan migrate --force --no-interaction

echo "==> Starting services..."
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf

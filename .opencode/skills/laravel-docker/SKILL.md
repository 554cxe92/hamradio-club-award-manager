---
name: laravel-docker
description: Docker and Docker Compose setup for Laravel development and deployment on Linux, including PHP-FPM, Nginx, MySQL, Redis, queue workers, and multi-stage production builds
---

## What I do

- Create Dockerfiles for Laravel with PHP-FPM and required extensions
- Write docker-compose.yml for full development stacks (app, db, redis, mailpit, queue)
- Configure Nginx for Laravel with proper PHP-FPM upstream
- Set up multi-stage builds for production images
- Handle file permissions, storage links, and artisan commands in containers
- Configure queue workers and scheduler as separate services
- Manage environment variables and secrets in Docker contexts

## Docker Compose structure

```yaml
services:
  app:
    build:
      context: .
      dockerfile: Dockerfile
    volumes:
      - .:/var/www/html
    depends_on:
      mysql:
        condition: service_healthy
      redis:
        condition: service_started

  nginx:
    image: nginx:alpine
    ports:
      - "8080:80"
    volumes:
      - .:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      - app

  mysql:
    image: mysql:8.0
    environment:
      MYSQL_DATABASE: ${DB_DATABASE}
      MYSQL_ROOT_PASSWORD: ${DB_PASSWORD}
    volumes:
      - mysql_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 5s
      retries: 5

  redis:
    image: redis:7-alpine

  queue:
    build:
      context: .
      dockerfile: Dockerfile
    command: php artisan queue:work --sleep=3 --tries=3
    volumes:
      - .:/var/www/html
    depends_on:
      - app

  scheduler:
    build:
      context: .
      dockerfile: Dockerfile
    command: >
      sh -c "while true; do php artisan schedule:run --verbose; sleep 60; done"
    volumes:
      - .:/var/www/html
    depends_on:
      - app

volumes:
  mysql_data:
```

## Dockerfile pattern

```dockerfile
FROM php:8.3-fpm AS base

RUN apt-get update && apt-get install -y \
    libpng-dev libjpeg-dev libfreetype6-dev \
    libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring zip gd intl bcmath opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Development target
FROM base AS dev
RUN pecl install xdebug && docker-php-ext-enable xdebug

# Production target
FROM base AS prod
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts
COPY . .
RUN php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache \
    && chown -R www-data:www-data storage bootstrap/cache
```

## Nginx config for Laravel

```nginx
server {
    listen 80;
    root /var/www/html/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

## Common commands

```bash
# Initial setup
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed

# Run tests
docker compose exec app php artisan test
docker compose exec app php artisan test --filter=QsoTest

# Artisan commands
docker compose exec app php artisan make:model Qso -mfcr
docker compose exec app php artisan tinker
```

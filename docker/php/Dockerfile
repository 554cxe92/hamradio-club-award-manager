ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-fpm

RUN apt-get update \
    # Build-time deps (needed to compile PHP extensions, purged below)
    && apt-get install -y \
        libpng-dev \
        libonig-dev \
        libxml2-dev \
        libzip-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libgd-dev \
        libicu-dev \
    # Runtime deps
    && apt-get install -y \
        zip \
        unzip \
        libzip5 \
        default-mysql-client \
        pdftk-java \
        default-jre-headless \
    # Compile PHP extensions
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        xml \
        zip \
        $(php -r "echo PHP_VERSION_ID < 80500 ? 'opcache' : '';") \
    # Purge build-time deps
    && apt-get purge -y --auto-remove \
        libpng-dev \
        libonig-dev \
        libxml2-dev \
        libzip-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libgd-dev \
        libicu-dev \
        linux-libc-dev \
        libc6-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install Node.js (LTS) and npm
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install Composer

# Remove auto-generated .ini files for compiled-in extensions (intl)
RUN rm -f /usr/local/etc/php/conf.d/docker-php-ext-intl.ini
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy PHP config
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

# Copy entrypoint
COPY docker/php/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]


FROM php:8.5-fpm-bookworm

# Dependencias del sistema operativo
RUN apt-get update && apt-get install -y --no-install-recommends \
    libaio1 \
    libnsl2 \
    libicu-dev \
    libzip-dev \
    libonig-dev \
    libxml2-dev \
    unzip \
    git \
    $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

# Oracle Instant Client
COPY docker/php/oracle/instantclient-basic.zip /tmp/oracle/
COPY docker/php/oracle/instantclient-sdk.zip /tmp/oracle/

RUN mkdir -p /opt/oracle \
    && unzip -oq /tmp/oracle/instantclient-basic.zip -d /opt/oracle \
    && unzip -oq /tmp/oracle/instantclient-sdk.zip -d /opt/oracle \
    && ln -s /opt/oracle/instantclient_* /opt/oracle/instantclient \
    && echo "/opt/oracle/instantclient" \
    > /etc/ld.so.conf.d/oracle-instantclient.conf \
    && ldconfig \
    && rm -rf /tmp/oracle

# Extensiones adicionales de PHP
RUN docker-php-ext-install -j$(nproc) \
    bcmath \
    intl \
    pcntl \
    pdo_mysql \
    zip

# Extensión OCI8
RUN printf "instantclient,/opt/oracle/instantclient\n" \
    | pecl install oci8-3.4.1 \
    && docker-php-ext-enable oci8

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

EXPOSE 9000

CMD ["php-fpm"]

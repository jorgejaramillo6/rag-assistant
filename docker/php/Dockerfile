# Imagen base: PHP 8.4 oficial, versión de línea de comandos
FROM php:8.4-cli

# 1) Instala librerías del sistema que necesitan las extensiones de PHP
# 2) Compila e instala las extensiones de PHP
# 3) Borra la caché de apt para que la imagen pese menos
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libzip-dev libicu-dev \
    && docker-php-ext-install pdo_pgsql pgsql zip intl bcmath pcntl \
    && rm -rf /var/lib/apt/lists/*

# Configuración de PHP para desarrollo: cachear el código compilado
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=1'; \
        echo 'opcache.validate_timestamps=1'; \
        echo 'opcache.revalidate_freq=2'; \
        echo 'realpath_cache_size=4096K'; \
        echo 'realpath_cache_ttl=600'; \
    } > /usr/local/etc/php/conf.d/dev-performance.ini

# Copia Composer desde su imagen oficial (no hay que instalarlo a mano)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Carpeta de trabajo dentro del contenedor: ahí vivirá Laravel
WORKDIR /var/www/html
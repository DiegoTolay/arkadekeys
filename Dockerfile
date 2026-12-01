# ArkadeKeys · imagen para Render (PHP 8.3 + Apache + servidor WebSocket Ratchet)
FROM php:8.3-apache

# Extensión de MySQL para PDO y utilidades para Composer
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql

# Módulos de Apache: rewrite, y proxy para llevar /ws hacia el servidor WebSocket interno
RUN a2enmod rewrite proxy proxy_http proxy_wstunnel headers

# Composer (solo para instalar las dependencias)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --optimize-autoloader --no-scripts

COPY . .
# Apache sirve solo la carpeta public/; app/, config/ y .env quedan fuera de la web
COPY docker/vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
 && chown -R www-data:www-data /var/www/html

ENV PORT=10000
EXPOSE 10000
CMD ["/usr/local/bin/entrypoint.sh"]

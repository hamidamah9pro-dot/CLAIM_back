FROM php:8.3-apache

# Extensions PHP : PDO PostgreSQL/MySQL (base de données) et GD (redimensionnement des photos)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libpq-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pdo_mysql gd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini    /usr/local/etc/php/conf.d/app.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Le code est servi sous /hamid/ (les pages utilisent des chemins comme /hamid/index.html)
WORKDIR /var/www/html/hamid
COPY . .

# Dossier des photos envoyées (monté en volume par docker-compose)
RUN mkdir -p api/uploads/temp \
    && chown -R www-data:www-data /var/www/html/hamid \
    && chmod -R 755 /var/www/html/hamid \
    && chmod -R 775 api/uploads

EXPOSE 80

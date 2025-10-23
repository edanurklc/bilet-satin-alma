FROM php:8.2-apache

# Gerekli bağımlılıklar
RUN apt-get update && apt-get install -y \
    libsqlite3-dev sqlite3 \
    && docker-php-ext-install pdo pdo_sqlite

# Apache'nin varsayılan kök dizinini ayarla
WORKDIR /var/www/html

# Tüm proje dosyalarını kopyala
COPY . .

# Apache kullanıcısına izin ver
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 777 /var/www/html/database

# Apache 80 portunu aç
EXPOSE 80

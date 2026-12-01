FROM php:8.2-apache

# Enable Apache mod_rewrite and common PHP MySQL extensions
RUN a2enmod rewrite && docker-php-ext-install mysqli pdo pdo_mysql

# Copy website files and point Apache document root to public/
COPY . /var/www/html/

EXPOSE 80
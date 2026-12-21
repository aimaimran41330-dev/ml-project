# ---- stage 1: Composer autoloader (no runtime packages, dev tools excluded) ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
COPY src ./src
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --optimize-autoloader --no-scripts

# ---- stage 2: PHP + Apache runtime ----
FROM php:8.3-apache
LABEL org.opencontainers.image.title="php-api" \
      org.opencontainers.image.description="PHP API for the customer satisfaction research project"
ENV DB_PATH=/var/www/data/app.sqlite \
    DATASET_DIR=/data \
    ML_SERVICE_URL=http://ml-service:5000
WORKDIR /var/www/html
COPY docker/apache.conf /etc/apache2/conf-available/app.conf
RUN a2enconf app \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && mkdir -p /var/www/data \
    && chown -R www-data:www-data /var/www/data
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=5s --start-period=15s --retries=6 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/health") === false ? 1 : 0);'

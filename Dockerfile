# ---- Stage 1: build frontend assets ----
FROM node:20-alpine AS assets
WORKDIR /app
COPY package*.json .npmrc* ./
RUN npm ci
COPY . .
RUN npm run build

# ---- Stage 2: PHP + nginx (serves /public correctly, listens on port 8080) ----
FROM serversideup/php:8.3-fpm-nginx

USER root
RUN install-php-extensions intl bcmath gd exif zip
USER www-data

WORKDIR /var/www/html

# Install PHP dependencies first (better build caching)
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy the application code
COPY --chown=www-data:www-data . .

# Copy compiled frontend assets from stage 1
COPY --from=assets --chown=www-data:www-data /app/public ./public

RUN composer dump-autoload --optimize

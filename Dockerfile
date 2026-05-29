FROM php:8.2-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    sqlite \
    curl \
    git \
    composer

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_sqlite sqlite3 json

# Create app directory
WORKDIR /app

# Copy application files
COPY . .

# Create necessary directories with proper permissions
RUN mkdir -p /app/database /app/logs /app/uploads && \
    chmod 777 /app/database /app/logs /app/uploads

# Copy Nginx config
COPY nginx.conf /etc/nginx/nginx.conf

# Copy PHP-FPM config
RUN mkdir -p /app/config && \
    echo "listen = /run/php-fpm.sock\nuser = www-data\ngroup = www-data" > /app/config/php-fpm.conf

# Set environment to production
ENV APP_ENV=production
ENV DISPLAY_ERRORS=0

# Create startup script
RUN echo '#!/bin/sh\n\
php-fpm -D\n\
nginx -g "daemon off;"\n\
' > /app/start.sh && chmod +x /app/start.sh

EXPOSE 8080

CMD ["/app/start.sh"]

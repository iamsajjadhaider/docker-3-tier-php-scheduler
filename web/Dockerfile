# Base image: We start with an official PHP image that includes Apache web server.
# This base image will be used for both the 'web' (frontend) and 'worker' (background) services.
FROM php:8.2-apache

# --- 1. Install System Dependencies ---

# Update package lists and install necessary system tools and libraries.
RUN apt-get update && \
    # 'cron': ESSENTIAL for the 'worker' service to schedule and run commands automatically.
    # 'libzip-dev', 'libpng-dev', 'libjpeg-dev': Development libraries needed to compile PHP extensions.
    # 'libonig-dev': Required for the 'mbstring' extension.
    apt-get install -y \
        libzip-dev \
        libpng-dev \
        libjpeg-dev \
        cron \
        libonig-dev \
    --no-install-recommends && \
    # Clean up APT cache to keep the image size small
    rm -rf /var/lib/apt/lists/*

# --- 2. Install PHP Extensions ---

# Install the PHP extensions needed by the application:
# 'mysqli' and 'pdo_mysql' are required for PHP to connect to the MySQL database service.
RUN docker-php-ext-install mysqli pdo_mysql opcache

# --- 3. Configure Cron for the Worker Service ---

# Copy the local 'crontab' file (which contains the 'run worker.php every minute' instruction)
# into the system's cron directory inside the container.
COPY crontab /etc/cron.d/scheduler-cron

# Give the crontab file read permissions and ensure it is loaded by the cron daemon.
RUN chmod 0644 /etc/cron.d/scheduler-cron && \
    crontab /etc/cron.d/scheduler-cron

# --- 4. Configure Web Server (Apache) ---

# Enable the Apache rewrite module. This is useful for clean URLs.
RUN a2enmod rewrite

# Set the working directory where the application code will be mounted.
WORKDIR /var/www/html

# Expose port 80 (standard HTTP port) for the 'web' service.
EXPOSE 80

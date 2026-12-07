# Minor-version tag on purpose: `make up` builds with --pull, so every patch
# release lands on rebuild. tests/Integration/RuntimeSecurityTest.php guards the
# PHP2Shell floor (8.4.27).
FROM php:8.4-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    bash \
    git \
    curl \
    unzip \
    sqlite \
    sqlite-dev \
    icu-dev \
    oniguruma-dev \
    libzip-dev

# Install PHP extensions
RUN docker-php-ext-install \
    pdo \
    pdo_sqlite \
    intl \
    zip \
    mbstring \
    opcache

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Local embedding model for semantic search: Model2Vec potion-base-8M (MIT,
# https://huggingface.co/minishlab/potion-base-8M), run in plain PHP by
# src/Embedding/StaticModelEmbedder.php. Pinned to a revision and checked by
# hash; a new revision means new hashes and a new tests/Fixtures reference.
ARG MODEL_REVISION=bf8b056651a2c21b8d2565580b8569da283cab23
RUN mkdir -p /opt/models/potion-base-8M \
    && cd /opt/models/potion-base-8M \
    && curl -fsSL -o model.safetensors "https://huggingface.co/minishlab/potion-base-8M/resolve/${MODEL_REVISION}/model.safetensors" \
    && curl -fsSL -o vocab.txt "https://huggingface.co/minishlab/potion-base-8M/resolve/${MODEL_REVISION}/vocab.txt" \
    && printf '%s  %s\n' \
        f65d0f325faadc1e121c319e2faa41170d3fa07d8c89abd48ca5358d9a223de2 model.safetensors \
        1394523a67ddd404a825428018c0582a6998bcfa044ecbcbf1f4d71adb94c61c vocab.txt \
        | sha256sum -c - \
    && chmod -R a+rX /opt/models

# Configure PHP
COPY php.ini /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html

# Create www-data writable dirs
RUN mkdir -p /var/www/html/data /var/www/html/content \
    && chown -R www-data:www-data /var/www/html

USER www-data

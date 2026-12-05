FROM php:8.6-cli-bookworm@sha256:2f60422782f43c2c09507de56c8e9085aebcde8c8316b32332520383802115c4

# DOM (including Lexbor), SimpleXML, XML and XMLWriter are built into PHP 8.6.
# Rebuilding DOM separately loses the bundled Lexbor build configuration.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libonig-dev \
        libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
        mbstring \
        pdo_mysql \
        zip \
    && php -r 'foreach (["pdo_mysql", "mbstring", "dom", "xml", "xmlwriter", "simplexml", "zip"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "Missing extension: $extension\n"); exit(1); } }' \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2@sha256:0c8e663f14c94d07b3c45b175c51f5a14718508f21fe4dd7e54f09488dd0ed71 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

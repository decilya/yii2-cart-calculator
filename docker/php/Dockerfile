FROM php:8.3-fpm-bookworm

# bcmath нужен для денежной арифметики, mbstring - для Yii2 и PHPUnit.
# git и unzip нужны composer, libonig-dev - для сборки mbstring.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libonig-dev \
    && docker-php-ext-install bcmath mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Контейнер тестового стенда работает под root, composer об этом предупреждает.
# Переменная снимает предупреждение и исключает интерактивные вопросы.
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

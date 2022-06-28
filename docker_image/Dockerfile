FROM php:7.4-fpm
RUN php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');" > composer-setup.php \
    && php composer-setup.php \
    && php -r "unlink('composer-setup.php');" \
    && mv composer.phar /usr/local/bin/composer \
    && composer config -g repo.packagist composer https://mirrors.aliyun.com/composer/

RUN curl -sL https://deb.nodesource.com/setup_12.x | bash - \
    && curl -sS https://dl.yarnpkg.com/debian/pubkey.gpg | apt-key add - \
    && echo "deb https://dl.yarnpkg.com/debian/ stable main" | tee /etc/apt/sources.list.d/yarn.list

RUN apt-get update && apt-get install -y libmcrypt-dev libjpeg62-turbo-dev libfreetype6-dev git zlib1g-dev libpq-dev libpng-dev libzip-dev libonig-dev nodejs yarn libmagickwand-dev imagemagick cron vim procps
RUN pecl install imagick mcrypt \
    && docker-php-ext-enable imagick mcrypt \
    && docker-php-ext-install -j$(nproc) pdo_pgsql zip bcmath pcntl \
    && docker-php-ext-configure gd --with-freetype=/usr/include/ --with-jpeg=/usr/include/ \
    && docker-php-ext-install -j$(nproc) gd \
    && docker-php-ext-install -j$(nproc) soap \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug

COPY php.ini /usr/local/etc/php/
COPY www.conf /usr/local/etc/php-fpm.d/

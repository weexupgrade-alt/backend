FROM php:7.4-fpm
RUN php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');" > composer-setup.php \
    && php composer-setup.php \
    && php -r "unlink('composer-setup.php');" \
    && mv composer.phar /usr/local/bin/composer

# RUN mv /etc/apt/sources.list /etc/apt/sources.list.bak && \
# echo 'deb http://mirrors.163.com/debian/ jessie main non-free contrib' >> /etc/apt/sources.list && \
# echo 'deb http://mirrors.163.com/debian-security/ jessie/updates main non-free contrib' >> /etc/apt/sources.list

#install nodejs
RUN curl -sL https://deb.nodesource.com/setup_12.x | bash - \
    # && sed -i "s#deb.nodesource.com/node_10.x#mirrors.tuna.tsinghua.edu.cn/nodesource/deb_10.x#g" /etc/apt/sources.list.d/nodesource.list \
    && curl -sS https://dl.yarnpkg.com/debian/pubkey.gpg | apt-key add - \
    && echo "deb https://dl.yarnpkg.com/debian/ stable main" | tee /etc/apt/sources.list.d/yarn.list

RUN apt-get update && apt-get install -y libmcrypt-dev libjpeg62-turbo-dev libfreetype6-dev libpng-dev git zlib1g-dev libpq-dev libpng-dev libzip-dev libonig-dev nodejs yarn libmagickwand-dev imagemagick cron vim \
    && pecl install imagick mcrypt \
    && docker-php-ext-enable imagick mcrypt \
    && docker-php-ext-install -j$(nproc) mbstring pdo_pgsql zip bcmath pcntl \
    && docker-php-ext-configure gd --with-freetype-dir=/usr/include/ --with-jpeg-dir=/usr/include/ \
    && docker-php-ext-install -j$(nproc) gd \
    && docker-php-ext-install -j$(nproc) soap

COPY ./laravel-cron /etc/cron.d/laravel-cron
RUN crontab /etc/cron.d/laravel-cron && chmod 0644 /etc/cron.d/laravel-cron

COPY php.ini /usr/local/etc/php/
COPY www.conf /usr/local/etc/php-fpm.d/
ADD ./package.json ./yarn.lock /tmp/yarn-install/
RUN cd /tmp/yarn-install && yarn

ADD composer.json composer.lock  /tmp/composer-install/
ADD database /tmp/composer-install/database
RUN cd /tmp/composer-install && composer install --no-dev --no-scripts

COPY ./resources/assets /tmp/yarn-install/resources/assets
COPY ./webpack.mix.js /tmp/yarn-install
COPY ./.babelrc /tmp/yarn-install
RUN cd /tmp/yarn-install && yarn run production

COPY . /var/www/webapp
WORKDIR /var/www/webapp
RUN chmod +x /var/www/webapp/bin/supervisord_0.6.3_linux_amd64 \
    && cp -r /tmp/composer-install/vendor /var/www/webapp \
    && composer run-script post-install-cmd \
    && cp -r /tmp/yarn-install/public/* /var/www/webapp/public/ \
    && mv /tmp/yarn-install/node_modules /var/www/webapp/ \
    && awk '{gsub("/public", "");print}' /tmp/yarn-install/mix-manifest.json > public/mix-manifest.json \
    && chown www-data -R /var/www/webapp
CMD bash /var/www/webapp/start-up.sh
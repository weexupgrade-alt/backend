FROM registry.cn-shanghai.aliyuncs.com/iannil/php74:base

ADD ./package.json ./yarn.lock /tmp/yarn-install/
RUN cd /tmp/yarn-install && yarn

# composer 不能以root用户运行，新建一个用户
RUN useradd -m composer_user

ADD composer.json composer.lock  /home/composer_user/
ADD database /home/composer_user/database

RUN cd /home/composer_user/ && su composer_user -c 'composer install --no-dev --no-scripts'

COPY ./resources/assets /tmp/yarn-install/resources/assets
COPY ./webpack.mix.js /tmp/yarn-install
COPY ./.babelrc /tmp/yarn-install
COPY ./vimrc.local /etc/vim/
RUN cd /tmp/yarn-install && yarn run production

COPY . /var/www/webapp
WORKDIR /var/www/webapp
RUN chmod +x /var/www/webapp/bin/supervisord_0.6.3_linux_amd64 \
    && cp -r /home/composer_user/vendor /var/www/webapp \
    && su composer_user -c 'composer install' \
    && su composer_user -c 'composer run-script post-install-cmd' \
    && cp -r /tmp/yarn-install/public/* /var/www/webapp/public/ \
    && mv /tmp/yarn-install/node_modules /var/www/webapp/ \
    && awk '{gsub("/public", "");print}' /tmp/yarn-install/mix-manifest.json > public/mix-manifest.json \
    && sed -i 's/rights=\"none\" pattern=\"PDF\"/rights=\"read|write\" pattern=\"PDF\"/g' /etc/ImageMagick-6/policy.xml \
    && chown -R www-data /var/www/webapp
RUN chmod a+x /var/www/webapp/wait-for-it.sh
CMD bash /var/www/webapp/start-up.sh

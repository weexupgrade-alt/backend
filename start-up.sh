#!/bin/bash
echo "start migrate"
cd /var/www/webapp && php artisan migrate --force
echo "migrate finshed"

echo "copy static files"
cp -R /var/www/webapp/public/* /var/www/html/

echo "start cron..."
cron

# echo "start supervisord..."
# /var/www/webapp/bin/supervisord_0.6.3_linux_amd64 -c /var/www/webapp/bin/laravel-worker.conf -d

echo "start swoole..."
php /var/www/webapp/bin/laravels start
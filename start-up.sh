#!/bin/bash
echo "wait redis"
./wait-for-it.sh redis:6379

echo "start migrate"
cd /var/www/webapp && php artisan migrate --force
echo "migrate finshed"

echo "start import admin permissions"
php artisan one:release:acl:import-admin-permissions-to-database
echo "import admin permissions finshed"

echo "copy static files"
cp -R /var/www/webapp/public/* /var/www/html/

echo "start cron..."
cron

echo "start supervisord..."
chmod a+x /var/www/webapp/bin/supervisord_0.6.3_linux_amd64
/var/www/webapp/bin/supervisord_0.6.3_linux_amd64 -c /var/www/webapp/bin/laravel-worker.conf -d

echo "start php-fpm..."
php-fpm

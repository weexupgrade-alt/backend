#!/bin/bash

echo "start migrate"
cd /var/www/webapp && php artisan migrate --force
echo "migrate finshed"

echo "restart queue..."
php artisan queue:restart

echo "copy static files"
cp -R /var/www/webapp/public/* /var/www/html/



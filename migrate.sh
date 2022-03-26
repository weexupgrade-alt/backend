USER=10000
php artisan splite:0-check
sleep 20
echo "移除迁移用户 {$USER}"
php artisan splite:1-commodity --user_id=$USER
echo "移除用户 {$USER} 小包完成"
sleep 20

echo "移除用户 {$USER} 大宗储位、box、item"
php artisan splite:2-1-bulk-release  --user_id=$USER
echo "移除用户 {$USER} 大宗储位、box、item 完成"
sleep 20

echo "移除用户 {$USER} 储位占用历史"
php artisan splite:2-2-bulk-history-release  --user_id=$USER
echo "移除用户 {$USER} 储位占用历史完成"
